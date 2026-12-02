<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Promotion;
use App\Models\PromotionCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Curated promotions: real codes and Vietnamese copy instead of random
 * "Khuyến mãi lorem ipsum" rows and 8-character gibberish codes.
 */
class PromotionSeeder extends Seeder
{
    public function run(): void
    {
        if (Promotion::query()->exists()) {
            $this->command?->info('Promotions already seeded, skipping.');

            return;
        }

        $now = Carbon::now();

        // type 1 = percentage, type 2 = fixed amount
        $promotions = [
            [
                'code' => 'MUALANDAU',
                'name' => 'Mua lần đầu',
                'description' => 'Giảm 15% cho đơn hàng đầu tiên của khách hàng mới.',
                'type' => 1,
                'value' => 15,
                'min_order_amount' => 200_000,
                'max_discount_amount' => 100_000,
                'usage_limit' => 200,
                'per_customer_limit' => 1,
                'first_time_customer_only' => true,
                'start_date' => $now->copy()->subDays(20),
                'end_date' => $now->copy()->addDays(40),
                'terms' => 'Chỉ áp dụng cho đơn hàng đầu tiên, không cộng dồn với mã khác.',
            ],
            [
                'code' => 'KHACHHANGTHANTHIET',
                'name' => 'Khách hàng thân thiết',
                'description' => 'Giảm 10% cho khách hàng quay lại, đơn từ 500.000đ.',
                'type' => 1,
                'value' => 10,
                'min_order_amount' => 500_000,
                'max_discount_amount' => 200_000,
                'usage_limit' => 500,
                'per_customer_limit' => 2,
                'start_date' => $now->copy()->subDays(45),
                'end_date' => $now->copy()->addDays(60),
                'terms' => 'Mỗi khách hàng được dùng tối đa 2 lần trong thời gian khuyến mãi.',
            ],
            [
                'code' => 'SALEHE2026',
                'name' => 'Sale hè 2026',
                'description' => 'Giảm 20% cho danh mục Thời trang.',
                'type' => 1,
                'value' => 20,
                'min_order_amount' => 300_000,
                'max_discount_amount' => 150_000,
                'usage_limit' => 300,
                'category' => 'Thời trang',
                'start_date' => $now->copy()->subDays(15),
                'end_date' => $now->copy()->addDays(30),
                'terms' => 'Áp dụng cho sản phẩm thuộc danh mục Thời trang.',
            ],
            [
                'code' => 'FREESHIP50K',
                'name' => 'Freeship 50.000đ',
                'description' => 'Giảm 50.000đ phí vận chuyển cho đơn từ 150.000đ.',
                'type' => 2,
                'value' => 50_000,
                'min_order_amount' => 150_000,
                'max_discount_amount' => null,
                'usage_limit' => 1000,
                'stackable' => true,
                'start_date' => $now->copy()->subDays(60),
                'end_date' => $now->copy()->addDays(90),
                'terms' => 'Có thể cộng dồn với khuyến mãi khác (trừ mã đã ghi rõ không cộng dồn).',
            ],
            [
                'code' => 'GIOHANGDAUTIEN',
                'name' => 'Giỏ hàng đầu tiên',
                'description' => 'Giảm ngay 30.000đ cho đơn đầu tiên từ 100.000đ.',
                'type' => 2,
                'value' => 30_000,
                'min_order_amount' => 100_000,
                'max_discount_amount' => null,
                'usage_limit' => 1000,
                'start_date' => $now->copy()->subDays(10),
                'end_date' => $now->copy()->addDays(50),
                'terms' => 'Mỗi khách hàng sử dụng một lần.',
            ],
            [
                'code' => 'THANHVIENVIP',
                'name' => 'Thành viên VIP',
                'description' => 'Giảm 25% cho đơn từ 1.000.000đ, tối đa 500.000đ.',
                'type' => 1,
                'value' => 25,
                'min_order_amount' => 1_000_000,
                'max_discount_amount' => 500_000,
                'usage_limit' => 100,
                'start_date' => $now->copy()->subDays(5),
                'end_date' => $now->copy()->addDays(25),
                'terms' => 'Dành cho khách hàng hạng VIP, không áp dụng đồng thời với mã khác.',
            ],
            [
                'code' => 'CUOITUAN',
                'name' => 'Cuối tuần rực rỡ',
                'description' => 'Giảm 12% mỗi cuối tuần cho đơn từ 250.000đ.',
                'type' => 1,
                'value' => 12,
                'min_order_amount' => 250_000,
                'max_discount_amount' => 80_000,
                'usage_limit' => 300,
                'start_date' => $now->copy()->subDays(7),
                'end_date' => $now->copy()->addDays(21),
                'terms' => 'Áp dụng từ 00:00 thứ Bảy đến 23:59 Chủ nhật.',
            ],
            [
                'code' => 'MUADONG',
                'name' => 'Mùa đông ấm áp',
                'description' => 'Giảm 18% cho danh mục Gia dụng.',
                'type' => 1,
                'value' => 18,
                'min_order_amount' => 350_000,
                'max_discount_amount' => 120_000,
                'usage_limit' => 300,
                'category' => 'Gia dụng',
                'start_date' => $now->copy()->subDays(12),
                'end_date' => $now->copy()->addDays(35),
                'terms' => 'Áp dụng cho sản phẩm thuộc danh mục Gia dụng.',
            ],
            [
                'code' => 'HOCSINHSINHVIEN',
                'name' => 'Học sinh – Sinh viên',
                'description' => 'Giảm 10% cho đơn từ 150.000đ khi xác thực email sinh viên.',
                'type' => 1,
                'value' => 10,
                'min_order_amount' => 150_000,
                'max_discount_amount' => 50_000,
                'usage_limit' => 500,
                'start_date' => $now->copy()->subDays(30),
                'end_date' => $now->copy()->addDays(150),
                'terms' => 'Cần xác thực email học sinh – sinh viên khi nhận hàng.',
            ],
            [
                'code' => 'THANHTOANQR',
                'name' => 'Thanh toán QR giảm giá',
                'description' => 'Giảm 20.000đ khi thanh toán bằng QR ngân hàng.',
                'type' => 2,
                'value' => 20_000,
                'min_order_amount' => 120_000,
                'max_discount_amount' => null,
                'usage_limit' => 1000,
                'start_date' => $now->copy()->subDays(8),
                'end_date' => $now->copy()->addDays(60),
                'terms' => 'Chỉ áp dụng cho đơn thanh toán qua QR/chuyển khoản.',
            ],
            [
                'code' => 'BLACKFRIDAY',
                'name' => 'Black Friday 2026',
                'description' => 'Giảm 30% toàn sàn, tối đa 300.000đ.',
                'type' => 1,
                'value' => 30,
                'min_order_amount' => 500_000,
                'max_discount_amount' => 300_000,
                'usage_limit' => 1000,
                'start_date' => $now->copy()->subDays(45),
                'end_date' => $now->copy()->subDays(10),
                'terms' => 'Chương trình đã kết thúc.',
            ],
            [
                'code' => 'TET2026',
                'name' => 'Tết sum vầy 2026',
                'description' => 'Giảm 100.000đ cho đơn từ 400.000đ dịp Tết.',
                'type' => 2,
                'value' => 100_000,
                'min_order_amount' => 400_000,
                'max_discount_amount' => null,
                'usage_limit' => 500,
                'start_date' => $now->copy()->addDays(7),
                'end_date' => $now->copy()->addDays(45),
                'terms' => 'Chương trình bắt đầu từ tuần sau.',
            ],
        ];

        foreach ($promotions as $data) {
            $promotion = Promotion::create([
                'name' => $data['name'],
                'description' => $data['description'],
                'type' => $data['type'],
                'value' => $data['value'],
                'min_order_amount' => $data['min_order_amount'],
                'max_discount_amount' => $data['max_discount_amount'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'usage_limit' => $data['usage_limit'],
                'used_count' => rand(0, min(25, $data['usage_limit'])),
                'is_active' => true,
                'stackable' => $data['stackable'] ?? false,
                'per_customer_limit' => $data['per_customer_limit'] ?? null,
                'first_time_customer_only' => $data['first_time_customer_only'] ?? false,
                'terms_and_conditions' => $data['terms'],
                'last_used_at' => $data['end_date']->isPast() ? null : $now->copy()->subDays(rand(0, 14)),
            ]);

            if (! empty($data['category'])) {
                $category = Category::query()
                    ->where('name->vi', $data['category'])
                    ->orWhere('name->en', $data['category'])
                    ->first();

                if ($category) {
                    $promotion->categories()->syncWithoutDetaching([$category->category_id]);
                }
            }

            PromotionCode::create([
                'promotion_id' => $promotion->promotion_id,
                'code' => $data['code'],
                'usage_limit' => $data['usage_limit'],
                'used_count' => 0,
                'is_active' => true,
            ]);
        }

        // Storewide programs shown on the promotions page; no code needed.
        $programs = [
            ['name' => 'Giảm 5% toàn sàn cuối tuần', 'description' => 'Tự động áp dụng cho đơn từ 200.000đ vào cuối tuần.', 'type' => 1, 'value' => 5, 'min_order_amount' => 200_000, 'max_discount_amount' => 50_000],
            ['name' => 'Giảm 50.000đ cho đơn từ 500.000đ', 'description' => 'Ưu đãi cho đơn hàng giá trị lớn.', 'type' => 2, 'value' => 50_000, 'min_order_amount' => 500_000, 'max_discount_amount' => null],
            ['name' => 'Ưu đãi thành viên mới', 'description' => 'Giảm 30.000đ cho tài khoản mới tạo trong 7 ngày.', 'type' => 2, 'value' => 30_000, 'min_order_amount' => 100_000, 'max_discount_amount' => null],
        ];

        foreach ($programs as $program) {
            Promotion::create([
                ...$program,
                'start_date' => $now->copy()->subDays(20),
                'end_date' => $now->copy()->addDays(40),
                'usage_limit' => 500,
                'used_count' => rand(0, 25),
                'is_active' => true,
                'stackable' => false,
                'terms_and_conditions' => 'Không cộng dồn với mã giảm giá khác.',
            ]);
        }

        $this->command?->info('Seeded '.count($promotions).' promotion codes + '.count($programs).' storewide programs.');
    }
}
