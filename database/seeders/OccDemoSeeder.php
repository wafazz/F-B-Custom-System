<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Occ\ChecklistTemplate;
use App\Models\Occ\TaskTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Sample Operations accounts and templates. Local machines only. */
class OccDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local'), 403, 'OccDemoSeeder runs on local only.');

        $branch = Branch::where('name', 'like', '%KLCC%')->firstOrFail();
        $make = function (string $key, string $name, string $role, bool $attach) use ($branch) {
            $u = User::firstOrCreate(['email' => "$key@occ.test"], ['name' => "TEST $name", 'password' => 'OccTest!2027']);
            $u->syncRoles([$role]);
            if ($attach) {
                $branch->staff()->syncWithoutDetaching([$u->id => ['employment_type' => 'full_time', 'is_active' => true]]);
            }

            return $u;
        };
        $make('owner', 'Owner', 'owner', false);
        $make('admin', 'HQ Admin', 'hq_admin', false);
        $make('manager', 'Manager', 'branch_manager', true);
        $make('ali', 'Ali', 'barista', true);
        $make('siti', 'Siti', 'barista', true);
        foreach (['opening' => 'TEST Opening checklist', 'closing' => 'TEST Closing checklist'] as $type => $name) {
            $t = ChecklistTemplate::firstOrCreate(['name' => $name], ['type' => $type, 'frequency' => 'daily', 'branch_id' => $branch->id]);
            if (! $t->items()->exists()) {
                $t->items()->create(['label' => 'Espresso machine checked', 'photo_required' => true, 'sort_order' => 1]);
                $t->items()->create(['label' => 'Counter wiped', 'photo_required' => false, 'sort_order' => 2]);
            }
        }
        TaskTemplate::firstOrCreate(['name' => 'TEST Clean barista station'], ['instruction' => 'Wipe and tidy the station.', 'frequency' => 'daily', 'due_time' => '23:00', 'assignee_role' => 'barista', 'needs_photos' => true, 'needs_approval' => true, 'branch_id' => $branch->id]);
    }
}
