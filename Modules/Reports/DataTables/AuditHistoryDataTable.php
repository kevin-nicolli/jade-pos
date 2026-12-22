<?php

namespace Modules\Reports\DataTables;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class AuditHistoryDataTable extends DataTable
{
    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)
            ->editColumn('created_at', function ($log) {
                return $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : '—';
            })
            ->addColumn('user_name', function ($log) {
                if ($log->user) {
                    return $log->user->name;
                }

                return $log->user_id ? 'User #' . $log->user_id : 'System';
            })
            ->editColumn('action', function ($log) {
                $action = strtolower((string) $log->action);
                $classes = match ($action) {
                    'created' => 'bg-emerald-50 text-emerald-700',
                    'deleted' => 'bg-red-50 text-red-700',
                    default => 'bg-amber-50 text-amber-700',
                };

                return '<span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ' . $classes . '">'
                    . e(Str::headline($action)) . '</span>';
            })
            ->addColumn('record', function ($log) {
                return Str::headline(class_basename((string) $log->auditable_type)) . ' #' . $log->auditable_id;
            })
            ->editColumn('reason', function ($log) {
                $reason = trim((string) $log->reason);

                return $reason !== '' ? $reason : '—';
            })
            ->addColumn('details', function ($log) {
                return $log->detailsSummary();
            })
            ->rawColumns(['action']);
    }

    public function query(AuditLog $model)
    {
        $query = $model->newQuery()->with('user');
        $filters = self::extractFilters();

        if ($filters['record_type'] !== '') {
            $recordType = $filters['record_type'];
            if (str_contains($recordType, '\\')) {
                $query->where('auditable_type', $recordType);
            } else {
                $query->where(function ($inner) use ($recordType) {
                    $inner->where('auditable_type', $recordType)
                        ->orWhere('auditable_type', 'like', '%\\' . $recordType);
                });
            }
        }

        if ($filters['record_id'] !== '') {
            $query->where('auditable_id', $filters['record_id']);
        }

        if ($filters['record'] !== '') {
            $record = $filters['record'];
            $query->where(function ($inner) use ($record) {
                $inner->where('auditable_type', 'like', '%' . $record . '%')
                    ->orWhere('auditable_id', 'like', '%' . $record . '%');
            });
        }

        if ($filters['user_id'] === 'system') {
            $query->whereNull('user_id');
        } elseif ($filters['user_id'] !== '') {
            $query->where('user_id', $filters['user_id']);
        } elseif ($filters['user_search'] !== '') {
            $search = $filters['user_search'];
            $query->whereHas('user', fn ($inner) => $inner->where('name', 'like', '%' . $search . '%'));
        }

        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }

        if ($filters['reason'] !== '') {
            $query->where('reason', 'like', '%' . $filters['reason'] . '%');
        }

        if ($filters['date_from'] !== '') {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== '') {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return array{record_type:string, record_id:string, record:string, user_id:string, user_search:string, action:string, reason:string, date_from:string, date_to:string}
     */
    public static function extractFilters(?Request $request = null): array
    {
        $request = $request ?? request();

        $recordType = trim((string) $request->query('record_type', $request->query('auditable_type', '')));
        $recordId = trim((string) $request->query('record_id', $request->query('auditable_id', '')));
        $record = trim((string) $request->query('record', ''));
        $userValue = trim((string) $request->query('user_id', ''));
        $userParam = trim((string) $request->query('user', ''));
        $userSearch = '';
        $userId = '';

        if ($userValue !== '') {
            if (strtolower($userValue) === 'system') {
                $userId = 'system';
            } elseif (ctype_digit($userValue)) {
                $userId = $userValue;
            } else {
                $userSearch = $userValue;
            }
        } elseif ($userParam !== '') {
            if (strtolower($userParam) === 'system') {
                $userId = 'system';
            } elseif (ctype_digit($userParam)) {
                $userId = $userParam;
            } else {
                $userSearch = $userParam;
            }
        }

        $recordId = ctype_digit($recordId) ? $recordId : '';
        $action = strtolower(trim((string) $request->query('action', '')));
        $reason = trim((string) $request->query('reason', ''));

        return [
            'record_type' => $recordType,
            'record_id' => $recordId,
            'record' => $record,
            'user_id' => $userId,
            'user_search' => $userSearch,
            'action' => $action,
            'reason' => $reason,
            'date_from' => self::normalizeDate((string) $request->query('date_from', $request->query('from', ''))),
            'date_to' => self::normalizeDate((string) $request->query('date_to', $request->query('to', ''))),
        ];
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('audit-history-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row'<'col-md-3'l><'col-md-5 mb-2'B><'col-md-4'f>> .
                                'tr' .
                                <'row'<'col-md-5'i><'col-md-7 mt-2'p>>")
            ->orderBy(0, 'desc')
            ->buttons(
                Button::make('csv')
                    ->text('<i class="bi bi-filetype-csv"></i> CSV'),
                Button::make('excel')
                    ->text('<i class="bi bi-file-earmark-excel-fill"></i> Excel'),
                Button::make('print')
                    ->text('<i class="bi bi-printer-fill"></i> Print'),
                Button::make('reset')
                    ->text('<i class="bi bi-x-circle"></i> Reset'),
                Button::make('reload')
                    ->text('<i class="bi bi-arrow-repeat"></i> Reload')
            );
    }

    protected function getColumns()
    {
        return [
            Column::make('created_at')
                ->title('Date / Time')
                ->className('text-left align-middle whitespace-nowrap'),

            Column::computed('user_name')
                ->title('User')
                ->orderable(false)
                ->className('text-left align-middle'),

            Column::make('action')
                ->title('Action')
                ->className('text-left align-middle'),

            Column::computed('record')
                ->title('Record')
                ->orderable(false)
                ->className('text-left align-middle'),

            Column::make('reason')
                ->title('Reason')
                ->width('22%')
                ->className('text-left align-middle break-words whitespace-pre-line max-w-xs'),

            Column::computed('details')
                ->title('Details')
                ->orderable(false)
                ->className('text-left align-middle'),
        ];
    }

    protected function filename(): string
    {
        return 'AuditHistory_' . date('YmdHis');
    }

    private static function normalizeDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : '';
    }
}
