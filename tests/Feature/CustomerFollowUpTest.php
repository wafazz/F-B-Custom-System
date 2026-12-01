<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Messaging\OnSendClient;
use App\Services\Orders\CustomerFollowUpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.onsend.enabled' => true,
        'services.onsend.api_token' => 'test-token',
        'services.onsend.followup_enabled' => true,
        'services.onsend.followup_template' => '',
        'services.onsend.send_delay_seconds' => 0,
    ]);
});

/** Paid order whose payment happened $minutesAgo minutes ago. */
function paidOrder(int $minutesAgo, array $overrides = []): Order
{
    return Order::factory()->create(array_merge([
        'status' => OrderStatus::Preparing,
        'payment_status' => PaymentStatus::Paid,
        'paid_at' => now()->subMinutes($minutesAgo),
        'customer_snapshot' => ['name' => 'Aisha', 'phone' => '60123456789'],
    ], $overrides));
}

it('sends one follow-up about an hour after payment and never again', function () {
    $order = paidOrder(65);

    $this->mock(OnSendClient::class, function ($mock) use ($order) {
        $mock->shouldReceive('sendText')
            ->once()
            ->with('60123456789', Mockery::on(fn ($m) => str_contains($m, 'Aisha') && str_contains($m, $order->number)))
            ->andReturn(['ok' => true, 'status' => 200, 'message_id' => 'm-1']);
    });

    $service = app(CustomerFollowUpService::class);
    expect($service->run()['sent'])->toBe(1);
    expect($service->run()['sent'])->toBe(0); // second run is a no-op

    $row = DB::table('customer_followups')->where('order_id', $order->id)->first();
    expect($row->recipient)->toBe('60123456789')
        ->and($row->message_id)->toBe('m-1')
        ->and($row->error)->toBeNull();
});

it('does not message orders paid less than an hour ago', function () {
    paidOrder(30);

    $this->mock(OnSendClient::class)->shouldNotReceive('sendText');

    expect(app(CustomerFollowUpService::class)->run()['sent'])->toBe(0);
});

it('ignores orders paid more than 3 hours ago (no backfill)', function () {
    paidOrder(60 * 5);

    $this->mock(OnSendClient::class)->shouldNotReceive('sendText');

    expect(app(CustomerFollowUpService::class)->run()['sent'])->toBe(0);
});

it('ignores unpaid, cancelled and refunded orders', function () {
    paidOrder(65, ['payment_status' => PaymentStatus::Unpaid]);
    paidOrder(65, ['status' => OrderStatus::Cancelled]);
    paidOrder(65, ['status' => OrderStatus::Refunded]);

    $this->mock(OnSendClient::class)->shouldNotReceive('sendText');

    expect(app(CustomerFollowUpService::class)->run()['sent'])->toBe(0);
});

it('strips symbols and spaces and turns a leading 0 into 60', function () {
    $order = paidOrder(65, ['customer_snapshot' => ['name' => 'Ben', 'phone' => '+(012) 345-6789 ']]);

    $this->mock(OnSendClient::class, function ($mock) {
        $mock->shouldReceive('sendText')->once()->with('60123456789', Mockery::any())->andReturn(['ok' => true, 'status' => 200]);
    });

    app(CustomerFollowUpService::class)->run();

    expect(DB::table('customer_followups')->where('order_id', $order->id)->value('recipient'))
        ->toBe('60123456789');
});

it('records why when the phone is too short to be valid', function () {
    $order = paidOrder(65, ['customer_snapshot' => ['name' => 'Ben', 'phone' => '0-12']]);

    $this->mock(OnSendClient::class)->shouldNotReceive('sendText');

    app(CustomerFollowUpService::class)->run();

    expect(DB::table('customer_followups')->where('order_id', $order->id)->value('error'))
        ->toContain('No valid customer phone');
});

it('does nothing when the customer follow-up toggle is off', function () {
    paidOrder(65);
    config(['services.onsend.followup_enabled' => false]);

    $this->mock(OnSendClient::class)->shouldNotReceive('sendText');

    expect(app(CustomerFollowUpService::class)->run()['skipped'])->toBeTrue();
});

it('uses the saved custom template', function () {
    paidOrder(65);
    config(['services.onsend.followup_template' => 'Thanks {customer}, order {order_number} at {branch}']);

    $this->mock(OnSendClient::class, function ($mock) {
        $mock->shouldReceive('sendText')
            ->once()
            ->with('60123456789', Mockery::on(fn ($m) => str_starts_with($m, 'Thanks Aisha, order ')))
            ->andReturn(['ok' => true, 'status' => 200]);
    });

    app(CustomerFollowUpService::class)->run();
});
