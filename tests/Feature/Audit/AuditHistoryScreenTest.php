<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Modules\Product\Entities\Product;
use Modules\Reports\DataTables\AuditHistoryDataTable;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class AuditHistoryScreenTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->admin = $this->adminUser();
    }

    private function makeLog(array $attributes, string $createdAt): AuditLog
    {
        $log = AuditLog::create(array_merge([
            'user_id' => $this->admin->id,
            'auditable_type' => Sale::class,
            'auditable_id' => 1,
            'action' => 'created',
            'reason' => 'Test reason',
            'before_json' => null,
            'after_json' => ['total_amount' => 100],
        ], $attributes));
        $log->timestamps = false;
        $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $log;
    }

    private function filteredIds(array $filters): array
    {
        $request = Request::create('/audit-history', 'GET', $filters);
        $this->app->instance('request', $request);

        return app(AuditHistoryDataTable::class)
            ->query(new AuditLog())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function test_audit_history_page_is_read_only_and_has_filters(): void
    {
        $this->actingAs($this->admin)
            ->get(route('audit-history.index'))
            ->assertOk()
            ->assertSee('Audit History')
            ->assertSee('Filter audit history')
            ->assertSee('This page is read-only.')
            ->assertSee('name="record_type"', false)
            ->assertSee('name="record_id"', false)
            ->assertSee('name="user_id"', false)
            ->assertSee('name="action"', false)
            ->assertSee('name="reason"', false)
            ->assertSee('Search reason text')
            ->assertSee('name="date_from"', false)
            ->assertSee('name="date_to"', false)
            ->assertSee(route('audit-history.index'), false);

        $this->post(route('audit-history.index'))->assertStatus(405);

        auth()->logout();
        $this->get(route('audit-history.index'))->assertRedirect(route('login'));
    }

    public function test_audit_history_filters_by_record_user_action_and_date(): void
    {
        $other = User::create([
            'name' => 'Other User',
            'email' => 'other@example.test',
            'password' => Hash::make('12345678'),
            'is_active' => 1,
        ]);

        $a = $this->makeLog([
            'auditable_type' => Sale::class,
            'auditable_id' => 10,
            'action' => 'created',
        ], '2026-12-20 09:00:00');
        $b = $this->makeLog([
            'user_id' => $other->id,
            'auditable_type' => Sale::class,
            'auditable_id' => 10,
            'action' => 'updated',
        ], '2026-12-21 10:00:00');
        $c = $this->makeLog([
            'auditable_type' => Product::class,
            'auditable_id' => 5,
            'action' => 'deleted',
        ], '2026-12-22 11:00:00');
        $d = $this->makeLog([
            'user_id' => null,
            'auditable_type' => Product::class,
            'auditable_id' => 5,
            'action' => 'created',
        ], '2026-12-23 12:00:00');

        $this->assertSame([$b->id, $a->id], $this->filteredIds(['record_type' => Sale::class]));
        $this->assertSame([$b->id, $a->id], $this->filteredIds(['record_type' => 'Sale']));
        $this->assertSame([$d->id, $c->id], $this->filteredIds(['record_id' => 5]));
        $this->assertSame([$b->id], $this->filteredIds([
            'record_type' => Sale::class,
            'record_id' => 10,
            'action' => 'updated',
        ]));
        $this->assertSame([$c->id, $a->id], $this->filteredIds(['user_id' => $this->admin->id]));
        $this->assertSame([$d->id], $this->filteredIds(['user_id' => 'system']));
        $this->assertSame([$d->id], $this->filteredIds(['user' => 'System']));
        $this->assertSame([$b->id], $this->filteredIds(['user' => 'Other']));
        $this->assertSame([$c->id], $this->filteredIds(['action' => 'deleted']));
        $this->assertSame([$c->id, $b->id], $this->filteredIds([
            'date_from' => '2026-12-21',
            'date_to' => '2026-12-22',
        ]));
        $this->assertSame([$d->id, $c->id], $this->filteredIds(['record' => 'Product']));
        $this->assertSame([$d->id, $c->id, $b->id, $a->id], $this->filteredIds(['date_from' => 'not-a-date']));

        $this->actingAs($this->admin)
            ->get(route('audit-history.index', ['record_type' => Sale::class, 'action' => 'updated']))
            ->assertOk()
            ->assertSee('Sale')
            ->assertSee('selected', false);
    }

    public function test_audit_history_filters_by_reason_text(): void
    {
        $damaged = $this->makeLog([
            'auditable_type' => Sale::class,
            'auditable_id' => 10,
            'action' => 'updated',
            'reason' => 'Damaged item return',
        ], '2026-12-20 09:00:00');
        $corrected = $this->makeLog([
            'auditable_type' => Product::class,
            'auditable_id' => 5,
            'action' => 'updated',
            'reason' => 'Corrected payment entry',
        ], '2026-12-21 09:00:00');
        $blankReason = $this->makeLog([
            'auditable_type' => Product::class,
            'auditable_id' => 6,
            'action' => 'created',
            'reason' => '',
        ], '2026-12-22 09:00:00');

        $this->assertSame([$damaged->id], $this->filteredIds(['reason' => 'damaged']));
        $this->assertSame([$damaged->id], $this->filteredIds(['reason' => 'ITEM return']));
        $this->assertSame([$corrected->id], $this->filteredIds(['reason' => 'payment']));
        $this->assertSame([$damaged->id], $this->filteredIds([
            'reason' => 'damaged',
            'record_type' => Sale::class,
            'record_id' => 10,
            'action' => 'updated',
        ]));
        $this->assertSame([], $this->filteredIds(['reason' => 'missing text']));
        $this->assertSame([$blankReason->id, $corrected->id, $damaged->id], $this->filteredIds(['reason' => ' ']));

        $this->actingAs($this->admin)
            ->get(route('audit-history.index', ['reason' => 'damaged item']))
            ->assertOk()
            ->assertSee('name="reason"', false)
            ->assertSee('value="damaged item"', false);
    }

    public function test_audit_history_datatable_ajax_returns_filtered_rows(): void
    {
        $saleLog = $this->makeLog([
            'auditable_type' => Sale::class,
            'auditable_id' => 10,
            'action' => 'created',
            'reason' => 'Sale created reason',
        ], '2026-12-20 09:00:00');
        $this->makeLog([
            'auditable_type' => Product::class,
            'auditable_id' => 5,
            'action' => 'deleted',
            'reason' => 'Product deleted reason',
        ], '2026-12-21 09:00:00');

        $columns = [
            ['data' => 'created_at', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'user_name', 'name' => 'user_name', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'action', 'name' => 'action', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'record', 'name' => 'record', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'reason', 'name' => 'reason', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'details', 'name' => 'details', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
        ];

        $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('audit-history.index', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'record_type' => Sale::class,
                'record_id' => 10,
                'user_id' => $this->admin->id,
                'action' => 'created',
                'reason' => 'Sale created',
                'date_from' => '2026-12-20',
                'date_to' => '2026-12-20',
                'columns' => $columns,
                'order' => [['column' => 0, 'dir' => 'desc']],
                'search' => ['value' => '', 'regex' => 'false'],
            ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.record', 'Sale #10')
            ->assertJsonPath('data.0.reason', 'Sale created reason')
            ->assertJsonPath('data.0.user_name', $this->admin->name)
            ->assertJsonPath('data.0.id', $saleLog->id);
    }
}
