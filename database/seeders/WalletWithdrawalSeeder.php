<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Models\WalletWithdrawal;
use App\Services\WalletWithdrawalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A handful of cash-out requests so the seller wallet history and the admin
 * review queue (/admin/wallet-withdrawals) are not empty after a fresh seed.
 */
class WalletWithdrawalSeeder extends Seeder
{
    public function run(): void
    {
        if (WalletWithdrawal::query()->exists()) {
            $this->command?->info('Wallet withdrawals already seeded, skipping.');

            return;
        }

        $service = app(WalletWithdrawalService::class);

        $admin = User::query()->where('email', 'quan.nguyen@shopnest.vn')->first()
            ?? Role::where('name->en', 'Admin')->first()?->users()->first();

        $sellers = Role::where('name->en', 'Seller')->first()?->users()->take(6)->get() ?? collect();

        if ($sellers->isEmpty()) {
            $this->command?->info('No sellers available for withdrawal seeding.');

            return;
        }

        // amount + final state, one seller each (a seller can only have one
        // pending request at a time).
        $plans = [
            ['amount' => 300_000, 'state' => 'pending', 'days_ago' => 1],
            ['amount' => 450_000, 'state' => 'pending', 'days_ago' => 6],
            ['amount' => 800_000, 'state' => 'paid', 'days_ago' => 18],
            ['amount' => 1_200_000, 'state' => 'rejected', 'days_ago' => 12],
            ['amount' => 600_000, 'state' => 'cancelled', 'days_ago' => 9],
        ];

        foreach ($plans as $index => $plan) {
            $seller = $sellers[$index % $sellers->count()];
            $requestedAt = Carbon::now()->subDays($plan['days_ago'])->setTime(rand(8, 20), rand(0, 59));

            try {
                $withdrawal = $service->create($seller, (float) $plan['amount'], [
                    'bank_name' => 'Vietcombank',
                    'account_number' => fake()->numerify('##########'),
                    'account_name' => $seller->full_name,
                ]);

                // create() always stamps "now"; backdate so the list looks lived-in.
                $withdrawal->forceFill(['requested_at' => $requestedAt, 'created_at' => $requestedAt])->save();

                switch ($plan['state']) {
                    case 'paid':
                        if ($admin) {
                            $service->markPaid($admin, $withdrawal);
                        }
                        break;

                    case 'rejected':
                        if ($admin) {
                            $service->reject($admin, $withdrawal, 'Thông tin tài khoản ngân hàng không khớp với chủ ví.');
                        }
                        break;

                    case 'cancelled':
                        $service->cancel($seller, $withdrawal);
                        break;

                    default:
                        // stays pending, waiting for the admin review queue
                        break;
                }
            } catch (Throwable $exception) {
                $this->command?->warn('Withdrawal seed skipped for seller '.$seller->id.': '.$exception->getMessage());
            }
        }

        $this->command?->info('Seeded '.count($plans).' wallet withdrawal requests.');
    }
}
