<?php

namespace Tests\Feature\Performance;

use App\Exports\VisitHistoryExport;
use App\Filament\Admin\Resources\Kunjungans\Pages\ManageKunjungans;
use App\Filament\Admin\Resources\VisitHistories\Pages\ManageVisitHistories;
use App\Filament\Admin\Widgets\DisplayStatus;
use App\Filament\Admin\Widgets\GuestByBidangChart;
use App\Filament\SuperAdmin\Widgets\OpdRecapTable;
use App\Models\Kunjungan;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * Query counts on the paths that run all day (display poll, panel polls) and on
 * tables and exports whose row count grows with the data. These guard against
 * N+1 queries: adding rows must not add queries. Timings at volume are in
 * TESTING-REPORT.md section 15; they are not asserted here because they depend
 * on the machine.
 */
class QueryBudgetTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();

        // Fixed midday clock: visits made "a few minutes ago" must stay on today
        // (a run just after midnight used to push them to yesterday).
        $this->travelTo('2026-10-15 12:00:00');
    }

    /**
     * @return list<string>
     */
    private function queriesOf(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return $queries;
    }

    private function addVisits(int $count, array $overrides = []): void
    {
        $bidangId = $this->insertBidang($this->opd->id, 'B'.random_int(100, 999));

        for ($i = 0; $i < $count; $i++) {
            $this->insertVisit($this->opd->id, now()->subMinutes($i + 1)->format('Y-m-d H:i:s'), [
                'bidang_id' => $bidangId,
                'dicatat_oleh' => $this->officer->id,
                ...$overrides,
            ]);
        }
    }

    private function asOfficer(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->officer);
    }

    public function test_an_idle_display_poll_stays_within_two_queries_and_never_reads_visits(): void
    {
        $this->addVisits(30);
        $this->asDisplay()->get(route('display.status'))->assertOk();

        $queries = $this->queriesOf(fn () => $this->asDisplay()->get(route('display.status'))->assertOk());

        $this->assertLessThanOrEqual(2, count($queries), implode("\n", $queries));
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('from `kunjungan`', $sql);
        }
    }

    public function test_the_display_form_page_does_not_grow_with_the_number_of_visits(): void
    {
        // Warm-up: the system settings are read once per application and kept.
        $this->asDisplay()->get(route('display.show'))->assertOk();

        $this->addVisits(3);
        $few = count($this->queriesOf(fn () => $this->asDisplay()->get(route('display.show'))->assertOk()));

        $this->addVisits(40);
        $many = count($this->queriesOf(fn () => $this->asDisplay()->get(route('display.show'))->assertOk()));

        $this->assertSame($few, $many);
    }

    public function test_the_display_status_widget_poll_stays_within_its_current_budget(): void
    {
        // 12 queries today, 11 of them the same display_devices lookup (see the report);
        // this only stops the number from growing further.
        $this->asOfficer();
        $widget = Livewire::test(DisplayStatus::class);

        $queries = $this->queriesOf(fn () => $widget->call('checkSignatureRequest'));

        $this->assertLessThanOrEqual(12, count($queries), implode("\n", $queries));
    }

    public function test_tamu_hari_ini_does_not_add_queries_per_row(): void
    {
        $this->asOfficer();
        $this->addVisits(3);
        $page = Livewire::test(ManageKunjungans::class);
        $few = count($this->queriesOf(fn () => $page->call('$refresh')));

        $this->addVisits(22, ['sumber_input' => 'display']);
        $many = count($this->queriesOf(fn () => $page->call('$refresh')));

        $page->assertCountTableRecords(25);
        $this->assertSame($few, $many);
    }

    public function test_riwayat_kunjungan_does_not_add_queries_per_row(): void
    {
        $this->asOfficer();
        $this->addVisits(3);
        $few = count($this->queriesOf(fn () => Livewire::test(ManageVisitHistories::class)));

        $this->addVisits(22);
        $many = count($this->queriesOf(fn () => Livewire::test(ManageVisitHistories::class)->assertCountTableRecords(25)));

        $this->assertSame($few, $many);
    }

    public function test_the_bidang_chart_does_not_add_queries_per_bidang(): void
    {
        $this->asOfficer();
        $this->addVisits(2);
        $few = count($this->queriesOf(fn () => Livewire::withoutLazyLoading()->test(GuestByBidangChart::class)));

        foreach (range(1, 6) as $n) {
            $this->addVisits(2);
        }
        $many = count($this->queriesOf(fn () => Livewire::withoutLazyLoading()->test(GuestByBidangChart::class)));

        $this->assertSame($few, $many);
    }

    public function test_the_excel_export_does_not_add_queries_per_row(): void
    {
        $this->asOfficer();
        app()->instance('current_opd_id', $this->opd->id);
        $export = function (): void {
            $query = Kunjungan::query()->orderBy('waktu_datang');
            ob_start();
            app(VisitHistoryExport::class)->download($query)->sendContent();
            ob_end_clean();
        };

        $this->addVisits(5);
        $few = count($this->queriesOf($export));

        $this->addVisits(60);
        $many = count($this->queriesOf($export));

        $this->assertSame($few, $many);
        $this->assertLessThanOrEqual(3, $many, 'Satu chunk: kunjungan, bidang, petugas.');
    }

    public function test_the_super_admin_recap_table_does_not_add_queries_per_opd(): void
    {
        Filament::setCurrentPanel('super-admin');
        $this->actingAs($this->makeUser(null, 'super_admin'));

        $few = count($this->queriesOf(fn () => Livewire::withoutLazyLoading()->test(OpdRecapTable::class)));

        foreach (range(1, 8) as $n) {
            $opd = $this->makeOpd('VOL'.$n);
            $this->insertDisplay($opd->id, 'token-vol-'.$n);
            $this->insertVisit($opd->id, now()->format('Y-m-d H:i:s'));
        }
        $many = count($this->queriesOf(fn () => Livewire::withoutLazyLoading()->test(OpdRecapTable::class)));

        $this->assertSame($few, $many);
    }
}
