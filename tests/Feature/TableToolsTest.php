<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Search and filters above the tables (resources/js/table-tools.js). */
class TableToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_tables_have_filters(): void
    {
        $page = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))->assertOk();

        foreach (['teachersTable', 'studentDirectoryTable', 'coursesTable', 'invoicesTable', 'paymentsTable', 'logsTable'] as $id) {
            $this->assertMatchesRegularExpression('/<table data-tools-[^>]*id="'.$id.'"/', (string) $page->getContent(), $id);
        }
    }

    /** Every box there starts ticked, so a hidden row would still be cancelled. */
    public function test_the_cancel_unpaid_invoices_list_never_gets_filters(): void
    {
        $view = (string) file_get_contents(resource_path('views/admin/dashboard.blade.php'));
        $list = substr($view, 0, (int) strpos($view, '@foreach($cancellableInvoices'));
        $table = substr($list, (int) strrpos($list, '<table'));

        $this->assertStringStartsWith('<table', $table);
        $this->assertStringNotContainsString('data-tools', $table);
    }

    /** A filter whose column heading was renamed would silently never appear. */
    public function test_every_filter_points_to_a_column_or_a_marked_value(): void
    {
        foreach ((array) glob(resource_path('views/{*,*/*,*/*/*}.blade.php'), GLOB_BRACE) as $file) {
            preg_match_all('/<table[^>]*data-tools-filters="([^"]*)".*?<\/table>/s', (string) file_get_contents((string) $file), $tables, PREG_SET_ORDER);
            foreach ($tables as [$table, $filters]) {
                preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table, $heads);
                $heads = array_map(fn (string $h): string => trim(html_entity_decode(strip_tags($h))), $heads[1]);
                foreach (explode('|', $filters) as $filter) {
                    [$label, $head] = array_pad(explode(':', str_replace('*', '', $filter)), 2, null);
                    $this->assertTrue(
                        in_array($head ?? $label, $heads, true) || str_contains($table, 'data-f="'.$label.'"'),
                        basename((string) $file).": the \"{$filter}\" filter has no column",
                    );
                }
            }
        }
    }
}
