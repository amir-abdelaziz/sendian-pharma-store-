<?php

namespace Database\Seeders;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\PharmacyStatus;
use App\Enums\StaffRole;
use App\Models\Agent;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Pharmacy;
use App\Models\PharmacyDocument;
use App\Models\PharmacyStatusChange;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\CatalogService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\Settings;
use App\Services\StaffNotifier;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Deterministic, entirely fictional development data. Same input, same
 * records every time (no randomness). Never runs in production.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Sendian-Demo-2026';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be seeded in production.');
        }
        $catalog = app(CatalogService::class);
        $inventory = app(InventoryService::class);

        $staff = [];
        foreach ([['admin', 'Demo Administrator'], ['reviewer', 'Demo Reviewer'], ['inventory', 'Demo Inventory'], ['orders', 'Demo Orders'], ['finance', 'Demo Finance']] as [$role, $name]) {
            $staff[$role] = User::create(['name' => $name, 'email' => "{$role}@sendian.test", 'password' => self::PASSWORD, 'type' => 'staff', 'staff_role' => StaffRole::from($role), 'email_verified_at' => now(), 'locale' => 'ar']);
        }

        app(Settings::class)->put(Settings::PAYMENT, [
            'bank_transfer_enabled' => true,
            'cod_enabled' => true,
            'bank' => ['beneficiary_name' => 'Sendian Demo Trading (fictional)', 'bank_name' => 'Example Bank', 'account_number' => '000123456789', 'iban' => 'XX00EXAM00000000123456789', 'swift' => 'EXAMXXXX', 'instructions' => 'Write the order reference in the transfer description. Demo details — not a real account.'],
        ]);

        $data = [
            'مسكنات الألم' => [['باراسيتامول 500 ملغ أقراص', '0001234567890', 'Example Pharma Co', 'Example Distribution', 1400, 1250, 'علبة'], ['إيبوبروفين 400 ملغ أقراص', '0001234567906', 'Example Pharma Co', 'Example Distribution', 2200, 1975, 'علبة'], ['ديكلوفيناك جل 1٪', '0001234567913', 'Demo Labs', null, 1800, 1650, 'أنبوب']],
            'فيتامينات ومكملات' => [['فيتامين سي 1000 ملغ فوار', '0001234567920', 'Demo Labs', 'North Agency', 3200, 3000, 'أنبوب'], ['فيتامين د3 5000 وحدة', '0001234567937', 'Demo Labs', 'North Agency', 4500, 4100, 'علبة'], ['أوميغا 3 كبسولات', '0001234567944', 'Sample Health', 'North Agency', 6000, 5500, 'علبة'], ['زنك 50 ملغ أقراص', '0001234567951', 'Sample Health', null, 2500, 2300, 'علبة']],
            'مضادات حيوية' => [['أموكسيسيلين 500 ملغ كبسولات', '0001234567968', 'Example Pharma Co', 'Example Distribution', 3800, 3500, 'علبة'], ['أزيثروميسين 250 ملغ أقراص', '0001234567975', 'Example Pharma Co', 'Example Distribution', 5200, 4800, 'علبة']],
            'العناية بالجلد' => [['كريم مرطب للبشرة الجافة 100 مل', '0001234567982', 'Sample Health', null, 2800, 2600, 'عبوة'], ['واقي شمس SPF 50', '0001234567999', 'Sample Health', 'North Agency', 7500, 6900, 'عبوة']],
            'مستلزمات طبية' => [['شاش طبي معقم 10×10', '0001234568002', 'Demo Labs', null, 600, 520, 'عبوة'], ['ميزان حرارة رقمي', '0001234568019', 'Demo Labs', 'Example Distribution', 3500, 3200, 'قطعة'], ['كمامات طبية 50 قطعة', '0001234568026', 'Sample Health', null, 1500, 1350, 'علبة']],
        ];
        $n = 0;
        foreach ($data as $category => $products) {
            foreach ($products as [$name, $barcode, $manufacturer, $agent, $original, $sale, $unit]) {
                $n++;
                $product = $catalog->saveProduct(null, [
                    'name' => $name, 'barcode' => $barcode, 'unit' => $unit,
                    'manufacturer_id' => $catalog->findOrCreateReference(Manufacturer::class, $manufacturer)->id,
                    'agent_id' => $agent ? $catalog->findOrCreateReference(Agent::class, $agent)->id : null,
                    'category_id' => $catalog->findOrCreateReference(Category::class, $category)->id,
                    'original_price_minor' => $original, 'sale_price_minor' => $sale, 'cost_price_minor' => intdiv($sale * 7, 10),
                    'is_active' => $n !== 14,
                ], $staff['inventory']);
                $catalog->addImage($product, $this->image($n, 0), $name);
                if ($n % 3 === 0) {
                    $catalog->addImage($product, $this->image($n, 1), $name);
                }
                // Two batches per product: the earlier expiry must be picked first (FEFO).
                if ($n !== 5) {
                    $inventory->receive($product, 'LOT-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT).'A', now()->addMonths(4 + $n)->toDateString(), 40 + $n * 5, 'A-'.$n, $staff['inventory'], 'Opening stock (demo)');
                    $inventory->receive($product, 'LOT-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT).'B', now()->addMonths(14 + $n)->toDateString(), 120, 'B-'.$n, $staff['inventory'], 'Opening stock (demo)');
                }
            }
        }
        // Edge cases for the warehouse views.
        $inventory->receive(Product::where('barcode', '0001234567937')->first(), 'LOT-005A', now()->addDays(30)->toDateString(), 8, 'A-5', $staff['inventory'], 'Opening stock (demo)');
        $q = $inventory->receive(Product::where('barcode', '0001234567890')->first(), 'LOT-001Q', now()->addMonths(9)->toDateString(), 25, 'Q-1', $staff['inventory'], 'Opening stock (demo)');
        $inventory->quarantine($q, 'Damaged outer carton (demo)', $staff['inventory']);

        /** @var array<string, User> $pharmacies */
        $pharmacies = [];
        foreach ([
            ['active', 'صيدلية النخيل', 'nakheel@pharmacy.test', PharmacyStatus::Active, true],
            ['second', 'صيدلية الواحة', 'waha@pharmacy.test', PharmacyStatus::Active, true],
            ['pending', 'صيدلية الأمل', 'amal@pharmacy.test', PharmacyStatus::PendingReview, true],
            ['changes', 'صيدلية الشفاء', 'shifa@pharmacy.test', PharmacyStatus::ChangesRequested, true],
            ['suspended', 'صيدلية الربيع', 'rabie@pharmacy.test', PharmacyStatus::Suspended, true],
            ['blocked', 'صيدلية المدينة', 'madina@pharmacy.test', PharmacyStatus::Blocked, false],
        ] as $i => [$key, $name, $email, $status, $verified]) {
            $pharmacy = Pharmacy::create(['name' => $name, 'phone' => '+000 55 000 10'.$i, 'contact_name' => 'مسؤول '.$name, 'address_line' => 'شارع المثال '.(10 + $i), 'city' => 'مدينة تجريبية', 'area' => 'الحي '.($i + 1), 'status' => $status, 'approved_at' => in_array($status, [PharmacyStatus::Active, PharmacyStatus::Suspended], true) ? now() : null,
                'status_message' => match ($status) {
                    PharmacyStatus::ChangesRequested => 'صورة الترخيص غير واضحة، نرجو رفع نسخة أوضح.', PharmacyStatus::Suspended => 'تم تعليق الحساب مؤقتاً لحين تحديث الترخيص.', PharmacyStatus::Blocked => 'تم حظر الحساب.', default => null
                }]);
            $user = User::create(['name' => 'مسؤول '.$name, 'email' => $email, 'password' => self::PASSWORD, 'type' => 'pharmacy', 'pharmacy_id' => $pharmacy->id, 'email_verified_at' => $verified ? now() : null, 'locale' => 'ar']);
            foreach (DocumentType::cases() as $type) {
                $path = "pharmacies/{$pharmacy->id}/documents/".Str::slug($type->value).'-demo.pdf';
                Storage::disk(config('sendian.uploads.private_disk'))->put($path, $this->pdf($type->value.' — '.$email));
                PharmacyDocument::create(['pharmacy_id' => $pharmacy->id, 'type' => $type, 'version' => 1, 'path' => $path, 'original_name' => $type->value.'.pdf', 'mime' => 'application/pdf', 'size' => 600, 'sha256' => hash('sha256', $path), 'uploaded_by' => $user->id,
                    'status' => match (true) {
                        $status === PharmacyStatus::ChangesRequested && $type === DocumentType::PharmacyLicense => DocumentStatus::ReplacementRequested, in_array($status, [PharmacyStatus::PendingReview, PharmacyStatus::ChangesRequested], true) => DocumentStatus::Submitted, default => DocumentStatus::Accepted
                    },
                    'request_note' => $status === PharmacyStatus::ChangesRequested && $type === DocumentType::PharmacyLicense ? 'الصورة غير واضحة.' : null]);
            }
            PharmacyStatusChange::create(['pharmacy_id' => $pharmacy->id, 'from_status' => null, 'to_status' => PharmacyStatus::PendingReview, 'actor_id' => $user->id]);
            if ($status !== PharmacyStatus::PendingReview) {
                PharmacyStatusChange::create(['pharmacy_id' => $pharmacy->id, 'from_status' => PharmacyStatus::PendingReview, 'to_status' => $status, 'actor_id' => $staff['reviewer']->id, 'reason' => $pharmacy->status_message]);
            } else {
                StaffNotifier::notify('pharmacy.registered', 'pharmacies.review', route('staff.pharmacies.show', $pharmacy, false), ['pharmacy' => $name], $pharmacy);
            }
            $pharmacies[$key] = $user;
        }

        // A few orders in different states, created through the real services.
        $carts = app(CartService::class);
        $checkout = app(CheckoutService::class);
        $orders = app(OrderService::class);
        $payments = app(PaymentService::class);
        $place = function (User $user, array $lines, string $method, string $key) use ($carts, $checkout) {
            foreach ($lines as $barcode => $qty) {
                $carts->setQuantity($user->pharmacy, Product::where('barcode', $barcode)->first(), $qty);
            }

            return $checkout->place($user->fresh(), $method, $key);
        };
        $buyer = $pharmacies['active'];
        // 1) COD, delivered, cash collected in full.
        $o1 = $place($buyer, ['0001234567890' => 10, '0001234567920' => 4], 'cod', '00000000-0000-4000-8000-000000000001');
        $orders->confirm($o1, $staff['orders']);
        $orders->startPreparing($o1, $staff['orders']);
        $orders->dispatch($o1, $staff['orders']);
        $orders->deliver($o1, $staff['orders']);
        $payments->recordCodCollection($o1, $o1->total_minor, 'COD-DEMO-0001', now()->toDateString(), 'Demo Driver', '00000000-0000-4000-8000-0000000000a1', $staff['finance']);
        // 2) COD, dispatched, cash not yet collected.
        $o2 = $place($buyer, ['0001234567906' => 6], 'cod', '00000000-0000-4000-8000-000000000002');
        $orders->confirm($o2, $staff['orders']);
        $orders->startPreparing($o2, $staff['orders']);
        $orders->dispatch($o2, $staff['orders']);
        // 3) Bank transfer with a receipt waiting for review.
        $o3 = $place($buyer, ['0001234567944' => 3, '0001234568002' => 20], 'bank_transfer', '00000000-0000-4000-8000-000000000003');
        $payments->submitTransfer($o3, $buyer, 'TRF-DEMO-778899', $o3->total_minor, null);
        // 4) Bank transfer, paid and dispatched.
        $o4 = $place($pharmacies['second'], ['0001234567968' => 5], 'bank_transfer', '00000000-0000-4000-8000-000000000004');
        $s4 = $payments->submitTransfer($o4, $pharmacies['second'], 'TRF-DEMO-112233', $o4->total_minor, null);
        $payments->acceptTransfer($s4, $o4->total_minor, 'TRF-DEMO-112233', now()->toDateString(), $staff['finance']);
        $orders->confirm($o4, $staff['orders']);
        $orders->startPreparing($o4, $staff['orders']);
        $orders->dispatch($o4, $staff['orders']);
        // 5) New bank-transfer order awaiting payment.
        $place($pharmacies['second'], ['0001234567982' => 2], 'bank_transfer', '00000000-0000-4000-8000-000000000005');
        // Something left in a cart.
        $carts->setQuantity($buyer->pharmacy, Product::where('barcode', '0001234567999')->first(), 2);
    }

    private function image(int $n, int $variant): UploadedFile
    {
        $palette = [[27, 42, 71], [4, 120, 87], [50, 74, 120], [15, 118, 110], [67, 96, 147]];
        [$r, $g, $b] = $palette[($n + $variant) % count($palette)];
        $im = imagecreatetruecolor(800, 600);
        imagefill($im, 0, 0, imagecolorallocate($im, 242, 245, 250));
        $main = imagecolorallocate($im, $r, $g, $b);
        $light = imagecolorallocate($im, 255, 255, 255);
        if ($variant === 0) {
            imagefilledrectangle($im, 250, 140, 550, 460, $main);
            imagefilledrectangle($im, 250, 140, 550, 210, imagecolorallocate($im, (int) ($r * 0.7), (int) ($g * 0.7), (int) ($b * 0.7)));
            imagefilledrectangle($im, 290, 260, 510, 300, $light);
            imagefilledrectangle($im, 290, 320, 440, 345, $light);
        } else {
            imagefilledellipse($im, 400, 300, 360, 360, $main);
            imagefilledrectangle($im, 370, 180, 430, 420, $light);
            imagefilledrectangle($im, 280, 270, 520, 330, $light);
        }
        imagestring($im, 5, 300, 480, 'DEMO IMAGE '.$n, $main);
        $path = tempnam(sys_get_temp_dir(), 'demo').'.png';
        imagepng($im, $path);

        return new UploadedFile($path, "demo-{$n}-{$variant}.png", 'image/png', null, true);
    }

    /** A tiny valid one-page PDF. */
    private function pdf(string $text): string
    {
        $text = preg_replace('/[^A-Za-z0-9 @._-]/', '', $text);
        $stream = "BT /F1 14 Tf 40 780 Td (DEMO DOCUMENT - fictional) Tj 0 -24 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
