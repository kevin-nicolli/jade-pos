<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class DatePresetsTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_date_presets_use_app_timezone_and_click_updates_dates_then_runs_report(): void
    {
        config(['app.timezone' => 'Asia/Manila']);
        Carbon::setTestNow(Carbon::parse('2026-12-24 18:00:00', 'UTC'));

        $html = Blade::render('<x-ui.date-presets />');

        $presets = [
            'today' => ['Today', '2026-12-25', '2026-12-25'],
            '7d' => ['7D', '2026-12-19', '2026-12-25'],
            '30d' => ['30D', '2026-11-26', '2026-12-25'],
            'this-month' => ['This Month', '2026-12-01', '2026-12-25'],
        ];

        foreach ($presets as $key => [$label, $from, $to]) {
            $this->assertStringContainsString('data-testid="date-preset-' . $key . '"', $html);
            $this->assertMatchesRegularExpression('/>\s*' . preg_quote($label, '/') . '\s*<\/button>/', $html);
            $this->assertStringContainsString(
                "x-on:click=\"\$wire.set('start_date', '{$from}', false); \$wire.set('end_date', '{$to}', false); \$wire.generateReport()\"",
                $html
            );
        }
    }
}
