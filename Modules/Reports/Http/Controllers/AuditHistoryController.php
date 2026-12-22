<?php

namespace Modules\Reports\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Reports\DataTables\AuditHistoryDataTable;

class AuditHistoryController extends Controller
{
    public function index(Request $request, AuditHistoryDataTable $dataTable)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $filters = AuditHistoryDataTable::extractFilters($request);

        $recordTypes = AuditLog::query()
            ->select('auditable_type')
            ->distinct()
            ->orderBy('auditable_type')
            ->pluck('auditable_type')
            ->mapWithKeys(fn ($type) => [$type => Str::headline(class_basename((string) $type))])
            ->all();

        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $actions = collect(['created', 'updated', 'deleted'])
            ->merge(AuditLog::query()->distinct()->pluck('action'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return $dataTable->render('reports::audit.index', compact('filters', 'recordTypes', 'users', 'actions'));
    }
}
