<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\CategorisationRule;
use App\Models\Category;
use App\Models\ReconciliationMatch;
use App\Models\User;
use App\Services\BusinessService;
use App\Services\ExpenseService;
use App\Services\Import\ImportEngine;
use App\Services\InvoiceService;
use App\Services\PeriodService;
use App\Services\Recon\ReconciliationService;
use App\Services\TransactionService;
use App\Support\SampleStatements;
use App\Tenancy\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Synthetic demonstration data ONLY. Every name, number and amount is invented; the business is
 * flagged is_demo so the UI shows "Synthetic demonstration data". Demo logins are documented in README.
 */
class DemoDataSeeder extends Seeder
{
    public const PASSWORD = 'demo-password-123';

    public const DEMO_TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    public function run(?string $today = null): void
    {
        $today ??= now()->toDateString();
        mt_srand(20261127);
        $K = 100;
        $owner = User::firstOrCreate(['email' => 'owner@demo.bizledger.test'], ['name' => 'Wanjiru Demo (owner)', 'password' => self::PASSWORD]);
        $acc = User::firstOrCreate(['email' => 'accountant@demo.bizledger.test'], ['name' => 'Amos Demo (accountant)', 'password' => self::PASSWORD]);
        $bk = User::firstOrCreate(['email' => 'bookkeeper@demo.bizledger.test'], ['name' => 'Beatrice Demo (bookkeeper)', 'password' => self::PASSWORD]);
        $vw = User::firstOrCreate(['email' => 'viewer@demo.bizledger.test'], ['name' => 'Victor Demo (viewer)', 'password' => self::PASSWORD]);

        // Demo owner and accountant are enrolled with a fixed, public, synthetic TOTP secret (demo only).
        foreach ([$owner, $acc] as $demoUser) {
            $demoUser->forceFill(['totp_secret' => self::DEMO_TOTP_SECRET, 'totp_confirmed_at' => now(), 'totp_last_step' => 0])->save();
        }

        $svc = app(BusinessService::class);
        $b = $svc->create($owner, 'Mama Njeri Hardware & Paints (synthetic)', 'retail', 'KES', 1, [
            ['name' => 'M-Pesa Till', 'kind' => 'mobile_money', 'opening_minor' => 18000 * $K, 'mask' => 'Till ••• 4471 (synthetic)'],
            ['name' => 'Sample Bank — Current', 'kind' => 'bank', 'opening_minor' => 320000 * $K, 'mask' => 'A/C ••• 0912 (synthetic)'],
            ['name' => 'Sample Bank — Savings', 'kind' => 'bank', 'opening_minor' => 150000 * $K, 'mask' => 'A/C ••• 7731 (synthetic)'],
            ['name' => 'Cash drawer', 'kind' => 'cash', 'opening_minor' => 9500 * $K],
        ], true);
        $b->users()->attach([$acc->id => ['role' => 'accountant'], $bk->id => ['role' => 'bookkeeper'], $vw->id => ['role' => 'viewer']]);

        $cur = app(CurrentBusiness::class);
        $cur->set($b, $owner, 'owner');
        $cat = fn ($n) => Category::where('name', $n)->first()->id;
        foreach ([['customer payment', 'Sales'], ['cash sale', 'Sales'], ['savannah cement', 'Stock purchases'], ['rift paints', 'Stock purchases'], ['kijani steel', 'Stock purchases'], ['rent', 'Rent'], ['salary', 'Salaries'], ['prepaid power', 'Utilities'], ['airtime', 'Airtime & data'], ['bank charges', 'Bank charges'], ['shell fuel', 'Transport & fuel'], ['matatu fare', 'Transport & fuel']] as $i => [$p, $c]) {
            CategorisationRule::create(['pattern' => $p, 'category_id' => $cat($c), 'source' => 'manual', 'priority' => 100 + $i]);
        }

        // Events per account. [date,time,desc,ref,amount_minor]
        $mp = [];
        $bank = [];
        $sav = [];
        $rc = 0;
        $payers = ['Wanjiru K.', 'J. Otieno', 'Amina H.', 'P. Kamau', 'Faith M.', 'D. Mutua', 'Grace N.', 'S. Wekesa', 'Halima A.', 'B. Kiplagat', 'Mercy W.', 'T. Njoroge'];
        $sup = [['Savannah Cement Co.', 85000, 140000], ['Rift Paints Ltd', 24000, 62000], ['Kijani Steel Works', 40000, 95000]];
        $rcpt = function () use (&$rc) {
            return 'SYN'.strtoupper(str_pad(base_convert((string) (++$rc), 10, 36), 5, '0', STR_PAD_LEFT)).'X';
        };
        $bn = 10000;
        $start = strtotime($today.' -86 days');
        for ($t = $start; $t <= strtotime($today.' -2 days'); $t += 86400) {
            $d = date('Y-m-d', $t);
            $dow = (int) date('w', $t);
            $dom = (int) date('j', $t);
            if ($dow !== 0) {
                foreach (range(1, mt_rand(3, 6)) as $_) {
                    $mp[] = [$d, sprintf('%02d:%02d', mt_rand(8, 18), mt_rand(0, 59)), 'Customer Payment from 07•• ••• '.mt_rand(100, 999).' - '.$payers[array_rand($payers)], $rcpt(), mt_rand(300, 9000) * $K];
                }
            }
            if ($dow === 1) {
                $s = $sup[array_rand($sup)];
                $bank[] = [$d, '10:30', 'EFT TO '.strtoupper($s[0]).' (synthetic)', 'BNK'.(++$bn), -mt_rand($s[1], $s[2]) * $K];
            }
            if ($dow === 5) {
                $sw = mt_rand(55000, 80000) * $K;
                $mp[] = [$d, '17:30', 'Withdraw to bank — sweep', $rcpt(), -$sw];
                $bank[] = [$d, '17:31', 'MPESA SWEEP IN', 'BNK'.(++$bn), $sw];
            }
            if ($dow !== 0 && mt_rand(1, 100) <= 45) {
                $mp[] = [$d, '12:15', ['Pay Till to ••4402 - Shell fuel (synthetic)', 'Pay Till to ••7731 - Matatu fare (synthetic)', 'Pay Till to ••2058 - Lunch caterer (synthetic)'][mt_rand(0, 2)], $rcpt(), -mt_rand(250, 3200) * $K];
            }
            if ($dom === 1) {
                $bank[] = [$d, '09:00', 'STANDING ORDER RENT - KITENGELA PLAZA (synthetic)', 'BNK'.(++$bn), -45000 * $K];
            }
            if ($dom === 5) {
                $bank[] = [$d, '11:00', 'SALARY - A. MWENDWA (synthetic)', 'BNK'.(++$bn), -28000 * $K];
                $bank[] = [$d, '11:01', 'SALARY - C. OMONDI (synthetic)', 'BNK'.(++$bn), -34000 * $K];
            }
            if ($dom === 10) {
                $mp[] = [$d, '08:15', 'Pay Bill to 888880 - Prepaid power (synthetic)', $rcpt(), -7800 * $K];
            }
            if ($dom === 14 || $dom === 28) {
                $mp[] = [$d, '08:40', 'Airtime / data bundle (synthetic)', $rcpt(), -1000 * $K];
            }
            if ($dom === 20) {
                $bank[] = [$d, '14:00', 'BANK CHARGES / LEDGER FEE', 'BNK'.(++$bn), -mt_rand(900, 1600) * $K];
            }
            if ($dow === 3 && mt_rand(1, 100) <= 40) {
                $sav[] = [$d, '10:00', 'INTEREST CREDIT (synthetic)', 'SAV'.(++$bn), mt_rand(150, 600) * $K];
            }
        }

        // Customers + invoices (40). Payments for some arrive in the bank statement below.
        $inv = app(InvoiceService::class);
        $customers = ['Acme Builders Ltd', 'Mwalimu Contractors', 'Sunrise Academy', 'Kijiji Homes', 'Ndovu Interiors', 'Savanna Lodge', 'Tumaini Clinic', 'Baraka Gardens'];
        $invoices = [];
        for ($i = 1; $i <= 40; $i++) {
            $cust = $customers[$i % 8];
            if ($i === 38) {
                $cust = 'Acme Builders Ltd';
            }
            $issue = date('Y-m-d', strtotime($today.' -'.(86 - $i * 2).' days'));
            $amt = $i === 38 ? 148500 * $K : mt_rand(8000, 120000) * $K;
            $invoices[$i] = $inv->create($cust, $issue, date('Y-m-d', strtotime($issue.' +14 days')), [['description' => 'Building materials supply', 'quantity' => 1, 'unit_minor' => $amt]]);
            if ($i <= 37 || $i === 38) {
                $inv->send($invoices[$i]);
            } elseif ($i <= 40 && $i % 2 === 0) {
                $inv->send($invoices[$i]);
            }
        }
        // Bank receipts: most invoices get paid (invoice 26 only partly, so a review item remains).
        for ($n = 1; $n <= 34; $n++) {
            $i = $invoices[$n];
            $frac = $n === 26 ? 0.5 : 1.0;
            $paid = (int) round($i->total_minor * $frac);
            $bank[] = [date('Y-m-d', strtotime($i->issue_date->toDateString().' +'.(3 + $n % 9).' days')), '10:05', 'TRF '.strtoupper($i->customer->name).' REF '.str_replace('-', '', $i->number).($frac < 1 ? ' PART' : ''), 'BNK'.(++$bn), $paid];
        }
        $bank[] = [date('Y-m-d', strtotime($today.' -3 days')), '09:30', 'TRF ACME BUILDERS LTD REF INV1038', 'BNK72001', $invoices[38]->total_minor];
        $mp[] = [date('Y-m-d', strtotime($today.' -2 days')), '14:02', 'Customer Payment from 07•• ••• 118 - J. Otieno', 'SYN9Q2R1X', 32000 * $K];
        $mp[] = [date('Y-m-d', strtotime($today.' -1 days')), '08:11', 'Pay Bill to 888880 - Prepaid power (synthetic)', 'SYN9Q3A2X', -4200 * $K];
        $mp[] = [date('Y-m-d', strtotime($today.' -1 days')), '08:13', 'Pay Bill to 888880 - Prepaid power (synthetic)', 'SYN9Q3A5X', -4200 * $K];
        $bank[] = [date('Y-m-d', strtotime($today.' -2 days')), '11:48', 'CASH DEP KITENGELA BR', 'BNK72044', 20000 * $K];
        $mp[] = [date('Y-m-d', strtotime($today.' -1 days')), '16:55', 'Pay Till to ••5530 - Mwangi Hardware Supplies (synthetic)', 'SYN9Q3B8X', -2350 * $K];
        $mp[] = [$today, '07:40', 'Pay Till to ••6190 - Kamau Mini Mart (synthetic)', 'SYN9Q4C1X', -1850 * $K];
        $sort = fn (&$a) => usort($a, fn ($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
        $sort($mp);
        $sort($bank);
        $sort($sav);

        $engine = app(ImportEngine::class);
        $dir = sys_get_temp_dir().'/bizledger-seed-'.getmypid();
        @mkdir($dir);
        $acct = fn ($n) => Account::where('name', $n)->first();
        file_put_contents("$dir/mpesa.csv", SampleStatements::mpesaCsv($mp, 18000 * $K));
        $engine->import($acct('M-Pesa Till'), "$dir/mpesa.csv", 'mpesa-statement-synthetic.csv', 'mpesa_csv', null, null, 'synthetic test data');
        file_put_contents("$dir/bank.csv", SampleStatements::bankDebitCreditCsv($bank, 320000 * $K));
        $engine->import($acct('Sample Bank — Current'), "$dir/bank.csv", 'bank-current-synthetic.csv', 'bank_debit_credit_csv', null, null, 'synthetic test data');
        SampleStatements::bankSignedXlsx($sav, "$dir/savings.xlsx", 150000 * $K);
        $engine->import($acct('Sample Bank — Savings'), "$dir/savings.xlsx", 'bank-savings-synthetic.xlsx', 'bank_signed_xlsx', null, null, 'synthetic test data');

        // Cash drawer entries and an expense with receipt.
        $tx = app(TransactionService::class);
        $cash = $acct('Cash drawer');
        for ($t = strtotime($today.' -30 days'); $t <= strtotime($today.' -2 days'); $t += 86400 * 2) {
            $tx->recordCash($cash, date('Y-m-d', $t), mt_rand(500, 6000) * $K, 'Cash sale (cashbook entry)', $cat('Sales'));
        }
        $exp = app(ExpenseService::class);
        $img = imagecreatetruecolor(240, 320);
        imagefill($img, 0, 0, imagecolorallocate($img, 250, 250, 250));
        imagestring($img, 3, 20, 20, 'SYNTHETIC RECEIPT', imagecolorallocate($img, 20, 20, 20));
        imagestring($img, 3, 20, 50, 'Njuguna Electrical', imagecolorallocate($img, 20, 20, 20));
        imagestring($img, 3, 20, 80, 'KES 38,500.00', imagecolorallocate($img, 20, 20, 20));
        imagepng($img, "$dir/receipt.png");
        $rd = date('Y-m-d', strtotime($today.' -19 days'));
        $exp->create('Njuguna Electrical', $rd, 38500 * $K, $cat('Repairs'), 'Shop rewiring (synthetic)', new UploadedFile("$dir/receipt.png", 'receipt.png', 'image/png', null, true));
        $exp->create('Kamau Mini Mart', $today, 1850 * $K, $cat('Other expense'), 'Tea and sugar for the shop (synthetic)');
        $bank2 = Account::where('name', 'Sample Bank — Current')->first();
        $tx->recordCash($bank2, date('Y-m-d', strtotime($today.' -19 days')), -38500 * $K, 'EFT TO NJUGUNA ELECTRICAL (synthetic)', $cat('Repairs'), 'BNK55120');

        $recon = app(ReconciliationService::class);
        $recon->scan();
        // The owner approves every high-confidence invoice match (score 85+); lower scores stay for review.
        foreach (ReconciliationMatch::where('target_type', 'invoice')->where('score', '>=', 85)->where('state', 'proposed')->get() as $m) {
            if ($m->transaction->reference === 'BNK72001') {
                continue; // kept as the hand-crafted review item
            }
            try {
                $recon->confirm($m->fresh());
            } catch (\Throwable) {
                // already resolved through another candidate
            }
        }
        // Close the two oldest full months to demonstrate period locks.
        $months = array_unique(array_map(fn ($e) => substr($e[0], 0, 7), $bank));
        sort($months);
        $periods = app(PeriodService::class);
        foreach (array_slice($months, 0, 1) as $m) {
            if ($m < date('Y-m', strtotime($today))) {
                $periods->lock($m);
            }
        }
        // Pending approvals for the demo: a bookkeeper-proposed match and an accountant's reopen request.
        $cur->set($b, $bk, 'bookkeeper');
        $part = ReconciliationMatch::whereHas('transaction', fn ($q) => $q->where('description', 'like', '%INV1026%'))->where('state', 'proposed')->orderByDesc('score')->first();
        if ($part) {
            $recon->confirm($part);
        }
        $cur->set($b, $acc, 'accountant');
        $periods->requestReopen($months[0], 'Auditor found a missing supplier invoice in this month');
        $cur->clear();
        array_map('unlink', glob("$dir/*"));
        @rmdir($dir);
    }
}
