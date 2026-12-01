<?php

namespace App\Console\Commands;

use App\Models\BillingSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\InvoiceGenerator;
use App\Services\InvoicePeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateInvoices extends Command
{
    protected $signature = 'billing:generate-invoices
        {--commit : Terbitkan invoice. Tanpa opsi ini hanya simulasi}
        {--catchup-days=3 : Susul invoice yang tanggal terbitnya terlewat dalam N hari terakhir (0 = hanya hari ini)}';

    protected $description = 'Terbitkan invoice pelanggan yang tanggal tagihannya hari ini (WIB), dan susul yang terlewat beberapa hari terakhir';

    public function handle(InvoiceGenerator $generator): int
    {
        $today = InvoicePeriod::today();
        $commit = (bool) $this->option('commit');
        $catchup = max(0, min(31, (int) $this->option('catchup-days')));
        $earliest = $today->subDays($catchup);
        $settings = BillingSetting::current();
        $requireFirstInvoice = ! config('billing.auto_first_invoice');

        $this->info(($commit ? 'TERBIT' : 'SIMULASI').' untuk '.$today->format('Y-m-d').' (WIB), susul '.$catchup.' hari');

        $months = [[$today->year, $today->month]];
        if ($earliest->format('Y-m') !== $today->format('Y-m')) {
            $months[] = [$earliest->year, $earliest->month];
        }

        $issued = $skipped = $failed = 0;

        foreach (Customer::whereNotIn('service_status', ['stopped', 'pending'])->orderBy('id')->get() as $customer) {
            $day = $customer->invoice_day ?? $settings->default_invoice_day;
            if ($day === null) {
                continue;
            }

            foreach ($months as [$year, $month]) {
                try {
                    $period = InvoicePeriod::forIssueMonth($year, $month, (int) $day);
                    $issuedOn = $period['issued_on'];

                    if ($issuedOn->gt($today) || $issuedOn->lt($earliest)) {
                        continue;
                    }

                    // Susulan tidak boleh menerbitkan ulang periode yang pernah punya invoice (termasuk void).
                    if (
                        ! $issuedOn->isSameDay($today)
                        && Invoice::where('customer_id', $customer->id)
                            ->whereDate('period_start', $period['period_start']->format('Y-m-d'))
                            ->exists()
                    ) {
                        continue;
                    }

                    if (! $commit) {
                        [$quote, $reason] = $generator->prepare($customer, $settings, $year, $month, $requireFirstInvoice);

                        if ($quote) {
                            $this->line($customer->code.' | AKAN TERBIT Rp'.number_format($quote['total'], 0, ',', '.').' (tanggal '.$issuedOn->format('Y-m-d').')');
                        } elseif (! str_starts_with((string) $reason, 'Sudah ada invoice')) {
                            $this->line($customer->code.' | DILEWATI: '.$reason);
                        }

                        continue;
                    }

                    [$invoice, $reason] = $generator->issue($customer->id, $year, $month, null, 'auto', $requireFirstInvoice);

                    if ($invoice) {
                        $issued++;
                        $this->line($customer->code.' | '.$invoice->number);
                    } elseif (! str_starts_with((string) $reason, 'Sudah ada invoice')) {
                        $skipped++;
                        $this->line($customer->code.' | dilewati: '.$reason);
                    }
                } catch (Throwable $e) {
                    $failed++;
                    Log::error('Gagal menerbitkan invoice otomatis', [
                        'customer_id' => $customer->id,
                        'exception' => get_class($e),
                        'message' => $e->getMessage(),
                    ]);
                    $this->error($customer->code.' | GAGAL: '.get_class($e));
                }
            }
        }

        if ($commit) {
            $this->info("Selesai: {$issued} terbit, {$skipped} dilewati, {$failed} gagal.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
