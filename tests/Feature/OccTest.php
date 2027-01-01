<?php

use App\Filament\Resources\ChecklistRunResource;
use App\Filament\Resources\ChecklistTemplateResource;
use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Resources\OccTaskResource;
use App\Filament\Resources\TaskTemplateResource;
use App\Filament\Resources\WalletResource;
use App\Models\Branch;
use App\Models\Occ\ChecklistRun;
use App\Models\Occ\ChecklistTemplate;
use App\Models\Occ\LeaveRequest;
use App\Models\Occ\OccTask;
use App\Models\Occ\TaskTemplate;
use App\Models\User;
use App\Services\Occ\LeaveService;
use App\Services\Occ\OccWorkService;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['services.onsend.api_token' => 'test']);
    Http::fake(['*' => Http::response(['success' => true])]);
    Storage::fake('local');
    Carbon::setTestNow('2027-01-04 08:00:00'); // Monday

    $this->branch = Branch::factory()->create(['status' => 'active']);
    $this->other = Branch::factory()->create(['status' => 'active']);
});

function occUser(string $role, ?Branch $branch = null, string $phone = ''): User
{
    $user = User::factory()->create(['phone' => $phone ?: '01'.random_int(10000000, 99999999)]);
    $user->assignRole($role);
    $branch?->staff()->attach($user->id, ['employment_type' => 'full_time', 'is_active' => true]);

    return $user;
}

function openingRun(Branch $branch, bool $photo = false): ChecklistRun
{
    $template = ChecklistTemplate::create(['name' => 'Opening', 'type' => 'opening', 'frequency' => 'daily', 'branch_id' => $branch->id]);
    $template->items()->create(['label' => 'Lights on', 'photo_required' => $photo]);
    test()->artisan('occ:tick')->assertSuccessful();

    return ChecklistRun::where('checklist_template_id', $template->id)->firstOrFail();
}

function capture(User $user, string $subject, int $id, string $kind)
{
    $token = test()->actingAs($user)->postJson('/staff/capture/token', compact('subject', 'id', 'kind'))->json('token');

    return test()->actingAs($user)->post('/staff/capture', [
        'token' => $token,
        'photo' => UploadedFile::fake()->image('c.jpg', 640, 480),
    ], ['Accept' => 'application/json']);
}

it('generates checklists and tasks once, on the right days', function () {
    openingRun($this->branch);
    TaskTemplate::create(['name' => 'Weekly', 'frequency' => 'weekly', 'weekday' => 1, 'due_time' => '12:00', 'assignee_role' => 'barista', 'branch_id' => $this->branch->id]);
    TaskTemplate::create(['name' => 'Tuesday only', 'frequency' => 'weekly', 'weekday' => 2, 'due_time' => '12:00', 'assignee_role' => 'barista']);
    TaskTemplate::create(['name' => 'Month end', 'frequency' => 'monthly', 'month_day' => 31, 'due_time' => '12:00', 'assignee_role' => 'barista', 'branch_id' => $this->branch->id]);

    $this->artisan('occ:tick');
    $this->artisan('occ:tick');

    expect(ChecklistRun::count())->toBe(1)->and(OccTask::pluck('name')->all())->toBe(['Weekly']);

    Carbon::setTestNow('2027-02-28 08:00:00');
    $this->artisan('occ:tick');
    expect(OccTask::where('name', 'Month end')->count())->toBe(1);
});

it('needs a reason for unticked items and a photo before ticking', function () {
    $run = openingRun($this->branch, photo: true);
    $staff = occUser('barista', $this->branch);
    $item = $run->items()->first();

    $this->actingAs($staff)->post("/staff/checklists/{$run->id}", ['items' => [$item->id => ['is_done' => true]]])
        ->assertSessionHasErrors("items.{$item->id}");
    $this->actingAs($staff)->post("/staff/checklists/{$run->id}", ['items' => [$item->id => ['is_done' => false]]])
        ->assertSessionHasErrors("items.{$item->id}");

    // One photo is not enough: both before and after are needed.
    capture($staff, 'item', $item->id, 'before')->assertOk();
    $this->actingAs($staff)->post("/staff/checklists/{$run->id}", ['items' => [$item->id => ['is_done' => true]]])
        ->assertSessionHasErrors("items.{$item->id}");
    capture($staff, 'item', $item->id, 'after')->assertOk();
    $this->actingAs($staff)->post("/staff/checklists/{$run->id}", ['items' => [$item->id => ['is_done' => true]]])
        ->assertSessionHasNoErrors();

    expect($run->fresh()->submitted_by)->toBe($staff->id)->and($run->fresh()->is_late)->toBeFalse();
    Storage::disk('local')->assertExists($item->photos()->first()->path);
    // Locked once submitted.
    $this->actingAs($staff)->postJson('/staff/capture/token', ['subject' => 'item', 'id' => $item->id, 'kind' => 'before'])->assertForbidden();
});

it('marks missed checklists late and alerts the owner and extra receivers once', function () {
    occUser('owner', phone: '0111111111');
    app(SettingsRepository::class)->set('occ.receivers', json_encode([['name' => 'x', 'phone' => '60122222222']]));
    $run = openingRun($this->branch);

    Carbon::setTestNow('2027-01-04 09:05:00');
    $this->artisan('occ:tick');
    $this->artisan('occ:tick');

    expect($run->fresh()->is_late)->toBeTrue();
    $sent = Http::recorded()->map(fn ($pair) => $pair[0]['phone_number'])->sort()->values()->all();
    expect($sent)->toBe(['60111111111', '60122222222']);
});

it('keeps branches apart and blocks customers', function () {
    $run = openingRun($this->branch);
    $outsider = occUser('barista', $this->other);
    $customer = User::factory()->create();
    $customer->assignRole('customer');

    $this->actingAs($outsider)->get("/staff/checklists/{$run->id}")->assertForbidden();
    $this->actingAs($outsider)->post("/staff/checklists/{$run->id}", ['items' => [1 => ['is_done' => true]]])->assertForbidden();
    $this->actingAs($outsider)->postJson('/staff/capture/token', ['subject' => 'item', 'id' => $run->items()->first()->id, 'kind' => 'before'])->assertForbidden();
    $this->actingAs($customer)->get('/staff')->assertForbidden();
});

it('runs a task through before and after photos, rejection and approval', function () {
    TaskTemplate::create(['name' => 'Clean', 'frequency' => 'daily', 'due_time' => '12:00', 'assignee_role' => 'barista', 'needs_approval' => true, 'branch_id' => $this->branch->id]);
    $this->artisan('occ:tick');
    $task = OccTask::firstOrFail();
    $staff = occUser('barista', $this->branch);
    $admin = occUser('hq_admin');

    capture($staff, 'task', $task->id, 'before')->assertOk();
    $this->actingAs($staff)->post("/staff/tasks/{$task->id}", [])->assertSessionHasErrors('task');
    capture($staff, 'task', $task->id, 'after')->assertOk();
    $this->actingAs($staff)->post("/staff/tasks/{$task->id}", [])->assertSessionHasNoErrors();
    expect($task->fresh()->status)->toBe('pending_approval');

    $photo = $task->photos()->first();
    $this->actingAs($staff)->get("/staff/photos/{$photo->id}")->assertForbidden();
    $this->actingAs($admin)->get("/staff/photos/{$photo->id}")->assertOk();

    app(OccWorkService::class)->rejectTask($task, $admin, 'Still dirty');
    // Old photos no longer count.
    $this->actingAs($staff)->post("/staff/tasks/{$task->id}", [])->assertSessionHasErrors('task');

    Carbon::setTestNow(now()->addMinute());
    capture($staff, 'task', $task->id, 'before')->assertOk();
    capture($staff, 'task', $task->id, 'after')->assertOk();
    $this->actingAs($staff)->post("/staff/tasks/{$task->id}", [])->assertSessionHasNoErrors();
    app(OccWorkService::class)->approveTask($task, $admin);

    expect($task->fresh()->status)->toBe('done')->and($task->photos()->count())->toBe(4);
});

it('uses each capture token once and only for its owner', function () {
    $run = openingRun($this->branch, photo: true);
    $staff = occUser('barista', $this->branch);
    $colleague = occUser('barista', $this->branch);
    $id = $run->items()->first()->id;
    $token = $this->actingAs($staff)->postJson('/staff/capture/token', ['subject' => 'item', 'id' => $id, 'kind' => 'before'])->json('token');
    $send = fn (User $u) => $this->actingAs($u)->post('/staff/capture', ['token' => $token, 'photo' => UploadedFile::fake()->image('c.jpg', 640, 480)], ['Accept' => 'application/json']);

    $send($colleague)->assertStatus(422);
    $send($staff)->assertStatus(422); // burnt by the first attempt
});

it('takes leave through replacement, manager and admin, then hands over tasks', function () {
    $staff = occUser('barista', $this->branch);
    $cover = occUser('barista', $this->branch);
    $manager = occUser('branch_manager', $this->branch);
    $otherManager = occUser('branch_manager', $this->other);
    $owner = occUser('owner');
    TaskTemplate::create(['name' => 'Mine', 'frequency' => 'daily', 'due_time' => '12:00', 'assignee_user_id' => $staff->id, 'branch_id' => $this->branch->id]);
    $this->artisan('occ:tick');

    $data = ['type' => 'annual', 'start_date' => '2027-01-04', 'end_date' => '2027-01-05', 'reason' => 'Trip'];
    $this->actingAs($staff)->post('/staff/leave', $data)->assertSessionHasErrors('replacement_user_id');
    $this->actingAs($staff)->post('/staff/leave', [...$data, 'replacement_user_id' => $otherManager->id])->assertSessionHasErrors('replacement_user_id');
    $this->actingAs($staff)->post('/staff/leave', [...$data, 'replacement_user_id' => $cover->id])->assertSessionHasNoErrors();
    $leave = LeaveRequest::firstOrFail();

    // Out of order and cross-branch approvals are refused.
    $this->actingAs($manager)->post("/staff/leave/{$leave->id}/approve")->assertForbidden();
    $this->actingAs($cover)->post("/staff/leave/{$leave->id}/approve")->assertRedirect();
    $this->actingAs($otherManager)->post("/staff/leave/{$leave->id}/approve")->assertForbidden();
    $this->actingAs($owner)->post("/staff/leave/{$leave->id}/approve")->assertForbidden();
    $this->actingAs($manager)->post("/staff/leave/{$leave->id}/approve")->assertRedirect();
    $this->actingAs($owner)->post("/staff/leave/{$leave->id}/approve")->assertRedirect();

    expect($leave->fresh()->status)->toBe('approved')
        ->and(OccTask::first()->user_id)->toBe($cover->id)
        ->and(OccTask::first()->cover_note)->toContain('covering');

    // The replacement is now unavailable to others, and cannot be on leave twice.
    $third = occUser('barista', $this->branch);
    $this->actingAs($third)->post('/staff/leave', [...$data, 'replacement_user_id' => $staff->id])->assertSessionHasErrors('replacement_user_id');
});

it('limits branch staff to replacements from their own branch', function () {
    $staff = occUser('barista', $this->branch);
    $colleague = occUser('cashier', $this->branch);
    occUser('barista', $this->other);
    $hq = occUser('hq_admin');
    $otherHq = occUser('ops_manager');
    $unassigned = occUser('barista');
    $service = app(LeaveService::class);

    expect($service->replacementOptions($staff)->pluck('id')->all())->toBe([$colleague->id])
        ->and($service->replacementOptions($unassigned))->toBeEmpty()
        ->and($service->replacementOptions($hq)->pluck('id')->all())->toContain($otherHq->id);

    $this->actingAs($unassigned)->post('/staff/leave', [
        'type' => 'annual', 'start_date' => '2027-01-04', 'end_date' => '2027-01-05', 'reason' => 'Trip', 'replacement_user_id' => $hq->id,
    ])->assertSessionHasErrors('replacement_user_id');
});

it('skips the manager step for a manager and needs a reason to reject', function () {
    $manager = occUser('branch_manager', $this->branch);
    $cover = occUser('barista', $this->branch);
    $admin = occUser('hq_admin');
    $leave = app(LeaveService::class)->apply($manager, ['type' => 'sick', 'start_date' => '2027-01-10', 'end_date' => '2027-01-10', 'reason' => 'Flu', 'replacement_user_id' => $cover->id]);

    app(LeaveService::class)->approve($leave, $cover);
    expect($leave->fresh()->status)->toBe('awaiting_final');
    $this->actingAs($admin)->post("/staff/leave/{$leave->id}/reject", [])->assertSessionHasErrors('reason');
    $this->actingAs($admin)->post("/staff/leave/{$leave->id}/reject", ['reason' => 'No'])->assertRedirect();
    expect($leave->fresh()->status)->toBe('rejected');
});

it('limits an owner-only account to the operations records in the admin', function () {
    $owner = occUser('owner');
    $this->actingAs($owner)->get(LeaveRequestResource::getUrl())->assertOk();
    $this->actingAs($owner)->get(ChecklistRunResource::getUrl())->assertOk();
    $this->actingAs($owner)->get(OccTaskResource::getUrl())->assertOk();
    $this->actingAs($owner)->get(ChecklistTemplateResource::getUrl())->assertForbidden();
    $this->actingAs($owner)->get(WalletResource::getUrl())->assertForbidden();
    $this->actingAs($owner)->get('/admin/users')->assertForbidden();
    expect($owner->can('viewAny', User::class))->toBeFalse();
});

it('opens the admin screens for HQ and keeps branch staff out', function () {
    $admin = occUser('hq_admin');
    openingRun($this->branch);
    foreach ([ChecklistTemplateResource::getUrl(), ChecklistTemplateResource::getUrl('create'), TaskTemplateResource::getUrl('create'), ChecklistRunResource::getUrl(), OccTaskResource::getUrl(), LeaveRequestResource::getUrl(), '/admin/operations-settings'] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
    $this->actingAs(occUser('branch_manager', $this->branch))->get(LeaveRequestResource::getUrl())->assertForbidden();
});

it('shows the staff screens', function () {
    $run = openingRun($this->branch);
    TaskTemplate::create(['name' => 'Clean', 'frequency' => 'daily', 'due_time' => '12:00', 'assignee_role' => 'barista', 'branch_id' => $this->branch->id]);
    $this->artisan('occ:tick');
    $staff = occUser('barista', $this->branch);

    foreach (['/staff', "/staff/checklists/{$run->id}", '/staff/tasks/'.OccTask::first()->id, '/staff/leave', '/staff/approvals'] as $url) {
        $this->actingAs($staff)->get($url)->assertOk();
    }
});

it('does not create checklists on closed days or for templates added after the deadline', function () {
    $hours = Branch::defaultOperatingHours();
    $hours['monday']['enabled'] = false;
    $this->branch->update(['operating_hours' => $hours]);
    $make = function (Branch $b) {
        $t = ChecklistTemplate::create(['name' => 'Opening', 'type' => 'opening', 'frequency' => 'daily', 'branch_id' => $b->id]);
        $t->items()->create(['label' => 'x']);
    };

    $make($this->branch);
    Carbon::setTestNow('2027-01-04 15:00:00');
    $make($this->other);
    $this->artisan('occ:tick');

    expect(ChecklistRun::count())->toBe(0);
});

it('lets the owner close a leave request the replacement never answered', function () {
    $staff = occUser('barista', $this->branch);
    $cover = occUser('barista', $this->branch);
    $owner = occUser('owner');
    $leave = app(LeaveService::class)->apply($staff, ['type' => 'annual', 'start_date' => '2027-01-10', 'end_date' => '2027-01-10', 'reason' => 'x', 'replacement_user_id' => $cover->id]);

    $this->actingAs($owner)->post("/staff/leave/{$leave->id}/reject", ['reason' => 'No answer'])->assertRedirect();
    expect($leave->fresh()->status)->toBe('rejected');
});

it('offers logout on a 403 page and sends the person to login', function () {
    $customer = occUser('customer');
    foreach (['/staff', '/admin'] as $url) {
        $this->actingAs($customer)->get($url)->assertForbidden()
            ->assertInertia(fn ($page) => $page->component('errors/error')->where('status', 403)->where('account.name', $customer->name));
    }

    $this->post('/logout', ['switch_account' => true])->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs($customer)->post('/logout')->assertRedirect('/');
});

it('creates missing staff roles on migrate without touching existing ones', function () {
    $staff = occUser('barista', $this->branch);
    $permissions = Role::findByName('barista', 'web')->permissions()->count();
    Role::findByName('owner', 'web')->delete();

    (require database_path('migrations/2027_01_01_000100_create_missing_staff_roles.php'))->up();

    expect(Role::whereIn('name', User::STAFF_ROLES)->count())->toBe(count(User::STAFF_ROLES))
        ->and($permissions)->toBeGreaterThan(0)
        ->and(Role::findByName('barista', 'web')->permissions()->count())->toBe($permissions);
    $this->actingAs($staff)->get('/staff/leave')->assertOk();
});

it('shows who is signed in on staff pages and flags staff with no branch', function () {
    $this->actingAs(occUser('branch_manager', $this->branch))->get('/staff')->assertOk()
        ->assertInertia(fn ($page) => $page->where('staff.role', 'Branch manager')
            ->where('staff.branches', [$this->branch->name])->where('staff.needs_branch', false));
    $this->actingAs(occUser('barista'))->get('/staff/leave')->assertOk()
        ->assertInertia(fn ($page) => $page->where('staff.branches', [])->where('staff.needs_branch', true));
    $this->actingAs(occUser('hq_admin'))->get('/staff')->assertOk()
        ->assertInertia(fn ($page) => $page->where('staff.role', 'HQ admin')->where('staff.needs_branch', false));
});

it('sends branch staff to the staff area after login and everyone else to branches', function () {
    foreach (['barista' => '/staff', 'cashier' => '/staff', 'branch_manager' => '/staff', 'customer' => '/branches', 'hq_admin' => '/branches'] as $role => $home) {
        $user = occUser($role, $this->branch);
        $this->post('/login', ['identifier' => $user->email, 'password' => 'password'])->assertRedirect($home);
        $this->post('/logout');
    }

    // A page asked for before login still wins.
    $this->get('/staff/leave')->assertRedirect('/login');
    $this->post('/login', ['identifier' => occUser('barista', $this->branch)->email, 'password' => 'password'])->assertRedirect('/staff/leave');
});
