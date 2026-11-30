<?php

namespace Tests\Feature;

use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\Payment;
use App\Models\TransferSubmission;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real concurrency: separate operating-system processes, each with its own
 * PostgreSQL connection, racing on committed data.
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        // Forked workers committed real rows: wipe every table explicitly so no other test can see them.
        DB::reconnect();
        $tables = collect(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename <> 'migrations'"))->pluck('tablename');
        DB::statement('TRUNCATE TABLE '.$tables->map(fn ($t) => '"'.$t.'"')->implode(', ').' RESTART IDENTITY CASCADE');
        parent::tearDown();
    }

    /** @param list<callable(): string> $jobs @return list<string> */
    private function race(array $jobs): array
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is not available');
        }
        $dir = sys_get_temp_dir().'/race-'.Str::random(8);
        mkdir($dir);
        $start = microtime(true) + 0.4;
        DB::disconnect();
        $pids = [];
        foreach ($jobs as $i => $job) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    DB::reconnect();
                    usleep((int) max(0, ($start - microtime(true)) * 1_000_000)); // line everyone up
                    $result = $job();
                } catch (\Throwable $e) {
                    $result = 'error:'.class_basename($e).':'.$e->getMessage();
                }
                file_put_contents("{$dir}/{$i}", $result);
                posix_kill(posix_getpid(), SIGKILL); // leave without running the parent's shutdown handlers
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();
        $out = [];
        foreach ($jobs as $i => $job) {
            $out[] = is_file("{$dir}/{$i}") ? file_get_contents("{$dir}/{$i}") : 'missing';
        }

        return $out;
    }

    public function test_simultaneous_orders_compete_for_the_last_unit_and_only_one_wins(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 1);
        $buyers = [];
        for ($i = 0; $i < 6; $i++) {
            $buyers[] = $user = $this->pharmacyUser();
            app(CartService::class)->setQuantity($user->pharmacy, $product, 1);
        }
        $results = $this->race(array_map(fn (User $u) => function () use ($u) {
            $order = app(CheckoutService::class)->place(User::findOrFail($u->id), 'cod', (string) Str::uuid());

            return 'ok:'.$order->reference;
        }, $buyers));

        $wins = array_values(array_filter($results, fn ($r) => str_starts_with($r, 'ok:')));
        $this->assertCount(1, $wins, 'results: '.implode(' | ', $results));
        foreach (array_diff($results, $wins) as $loser) {
            $this->assertStringStartsWith('error:CheckoutChangedException', $loser);
        }
        $batch = InventoryBatch::sole();
        $this->assertSame([1, 1], [$batch->quantity_on_hand, $batch->quantity_reserved]);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, (int) OrderAllocation::sum('quantity'));
        $this->assertSame(1, InventoryMovement::where('type', 'reservation')->count());
    }

    public function test_the_same_checkout_submitted_in_parallel_creates_one_order(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 50);
        $user = $this->pharmacyUser();
        app(CartService::class)->setQuantity($user->pharmacy, $product, 3);
        $key = (string) Str::uuid();
        $results = $this->race(array_fill(0, 5, fn () => 'ok:'.app(CheckoutService::class)->place(User::findOrFail($user->id), 'cod', $key)->reference));

        $this->assertCount(5, array_filter($results, fn ($r) => str_starts_with($r, 'ok:')), implode(' | ', $results));
        $this->assertCount(1, array_unique($results), 'every retry returned the same order');
        $this->assertSame(1, Order::count());
        $this->assertSame(3, InventoryBatch::sole()->quantity_reserved);
    }

    public function test_parallel_approvals_of_one_transfer_post_one_payment(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 50);
        $user = $this->pharmacyUser();
        $finance = $this->staff('finance');
        $order = $this->placeOrder($user, [$product->id => 2], 'bank_transfer');
        $submission = app(PaymentService::class)->submitTransfer($order, $user, 'TRF-RACE', null, null);
        $results = $this->race(array_fill(0, 4, fn () => 'ok:'.app(PaymentService::class)
            ->acceptTransfer(TransferSubmission::findOrFail($submission->id), $order->total_minor, 'TRF-RACE', now()->toDateString(), User::findOrFail($finance->id))->id));

        $this->assertCount(4, array_filter($results, fn ($r) => str_starts_with($r, 'ok:')), implode(' | ', $results));
        $this->assertSame(1, Payment::count());
        $this->assertSame($order->total_minor, $order->fresh()->paid_minor);
    }
}
