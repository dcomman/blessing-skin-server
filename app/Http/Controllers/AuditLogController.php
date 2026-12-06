<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\SyslogForwarder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    /** Hard cap for a single CSV export. */
    private const EXPORT_LIMIT = 50000;

    public function index(Request $request)
    {
        $logs = $this->filtered($request)->paginate(20)->withQueryString();
        $syslog = app(SyslogForwarder::class);

        $range = [];
        if ($logs->lastPage() > 1) {
            for ($page = max(1, $logs->currentPage() - 2); $page <= min($logs->lastPage(), $logs->currentPage() + 2); $page++) {
                $range[$page] = $logs->url($page);
            }
        }

        return view('admin.logs', [
            'rows' => $logs->items(),
            'labels' => $this->actionLabels(),
            'filters' => [
                'action' => $request->input('action'),
                'actor' => $request->input('actor'),
                'ip' => $request->input('ip'),
                'from' => $request->input('from'),
                'to' => $request->input('to'),
            ],
            'total' => AuditLog::count(),
            'retentionDays' => (int) option('audit_log_retention_days', 180),
            'syslog' => [
                'enabled' => $syslog->enabled(),
                'target' => $syslog->target(),
                'facility' => $syslog->facility(),
                'tag' => $syslog->tag(),
            ],
            'query' => $request->getQueryString(),
            'pagination' => [
                'current' => $logs->currentPage(),
                'last' => $logs->lastPage(),
                'total' => $logs->total(),
                'prev' => $logs->previousPageUrl(),
                'next' => $logs->nextPageUrl(),
                'range' => $range,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->limit(self::EXPORT_LIMIT);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');

            // BOM so Excel opens the UTF-8 file without mojibake.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'time', 'actor_id', 'actor_name', 'action', 'target', 'ip', 'detail']);

            foreach ($query->cursor() as $log) {
                fputcsv($out, [
                    $log->id,
                    optional($log->created_at)->toDateTimeString(),
                    $log->actor_id,
                    $log->actor_name,
                    $log->action,
                    $log->target_type ? $log->target_type.'#'.$log->target_id : '',
                    $log->ip,
                    $log->detail ? json_encode($log->detail, JSON_UNESCAPED_UNICODE) : '',
                ]);
            }

            fclose($out);
        }, 'audit-logs-'.date('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Send one probe message to the configured syslog target. Deliberately not
     * written to audit_logs: it is a connectivity check, not a state change.
     */
    public function testSyslog()
    {
        $result = app(SyslogForwarder::class)->test();

        return json(
            trans('audit.syslog.result.'.$result['code'], [
                'target' => $result['target'] ?? '',
                'detail' => $result['detail'] ?? '',
            ]),
            $result['ok'] ? 0 : 1,
            ['ok' => $result['ok'], 'code' => $result['code']]
        );
    }

    protected function filtered(Request $request)
    {
        $query = AuditLog::query()->orderByDesc('id');

        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }

        if ($actor = $request->input('actor')) {
            $query->where(function ($sub) use ($actor) {
                $sub->where('actor_name', 'like', '%'.$actor.'%')
                    ->orWhere('actor_id', $actor);
            });
        }

        if ($ip = $request->input('ip')) {
            $query->where('ip', 'like', '%'.$ip.'%');
        }

        if ($from = $request->input('from')) {
            $query->where('created_at', '>=', $from.' 00:00:00');
        }

        if ($to = $request->input('to')) {
            $query->where('created_at', '<=', $to.' 23:59:59');
        }

        return $query;
    }

    /**
     * Known actions (for the filter) plus anything already stored, mapped to
     * human labels. Unknown actions fall back to their raw name.
     */
    protected function actionLabels(): array
    {
        $used = AuditLog::query()->distinct()->pluck('action')->all();
        $all = array_unique(array_merge(AuditLogger::ACTIONS, $used));
        sort($all);

        $labels = [];
        foreach ($all as $action) {
            $key = 'audit.actions.'.$action;
            $label = trans($key);
            $labels[$action] = $label === $key ? $action : $label;
        }

        return $labels;
    }
}
