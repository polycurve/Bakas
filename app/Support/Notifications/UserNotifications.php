<?php

namespace App\Support\Notifications;

use App\Mail\NotificationEmail;
use App\Models\User;
use App\Support\Ui\StatusCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Notification center (Batch E-2): items are DERIVED from existing append-only
 * audit/ledger events; no notifications table exists. Unread state comes from
 * the per-user users.notifications_last_seen_at_utc marker stamped by
 * usp_MarkNotificationsRead.
 *
 * Scope/masking contract:
 * - Pending decisions are visible only to the role/step currently authorized
 *   (Program Head assigned-or-department-fallback, College Dean same, VPAA
 *   post-deadline, Registrar approved-for-application). No cross-scope rows.
 * - Notification text never contains student names/numbers or grade values:
 *   only subject/section/term codes, slip numbers, statuses and counts.
 * - Email mirrors are queued mailables behind bakas.notifications.email_enabled
 *   (default off); nothing is queued while the flag is off.
 */
class UserNotifications
{
    private const LIMIT = 20;

    /**
     * @return array{
     *     items: array<int, array{key: string, title: string, detail: string, url: string, icon: string, occurred_at_utc: string, is_unread: bool}>,
     *     unread_count: int,
     *     last_seen_at_utc: string|null
     * }
     */
    public function forUser(User $user): array
    {
        return $this->feedFor($user, self::LIMIT);
    }

    /**
     * Bounded latest-items preview for the topbar notification popover.
     *
     * @return array{
     *     items: array<int, array{key: string, title: string, detail: string, url: string, icon: string, occurred_at_utc: string, is_unread: bool}>,
     *     unread_count: int,
     *     last_seen_at_utc: string|null
     * }
     */
    public function previewFor(User $user, int $limit = 5): array
    {
        return $this->feedFor($user, max(1, min($limit, self::LIMIT)));
    }

    /**
     * @return array{
     *     items: array<int, array{key: string, title: string, detail: string, url: string, icon: string, occurred_at_utc: string, is_unread: bool}>,
     *     unread_count: int,
     *     last_seen_at_utc: string|null
     * }
     */
    private function feedFor(User $user, int $limit): array
    {
        [$unionSql, $bindings] = $this->eventUnion($user);
        $lastSeen = $this->lastSeenString($user);

        $rows = DB::select(
            "SELECT event_key, occurred_at_utc, sort_id, subject_code, section_code, term_code, extra, url_kind, url_id
             FROM ({$unionSql}) AS events
             ORDER BY occurred_at_utc DESC, sort_id DESC
             OFFSET 0 ROWS FETCH NEXT {$limit} ROWS ONLY",
            $bindings
        );

        $unreadCount = $this->countUnread($unionSql, $bindings, $lastSeen);

        $items = array_map(fn (object $row): array => $this->present($user, $row, $lastSeen), $rows);

        return [
            'items' => $items,
            'unread_count' => $unreadCount,
            'last_seen_at_utc' => $lastSeen,
        ];
    }

    /**
     * Lightweight unread summary for the topbar bell (no item rendering).
     *
     * @return array{unread_count: int, last_seen_at_utc: string|null}
     */
    public function summaryFor(User $user): array
    {
        [$unionSql, $bindings] = $this->eventUnion($user);
        $lastSeen = $this->lastSeenString($user);

        return [
            'unread_count' => $this->countUnread($unionSql, $bindings, $lastSeen),
            'last_seen_at_utc' => $lastSeen,
        ];
    }

    /**
     * Queue one email per unread item (bounded) when the config flag enables
     * email. Returns the number queued (0 while disabled). Content mirrors the
     * in-app items exactly, so the no-grade/no-identity contract applies.
     */
    public function sendNewNotificationEmails(User $user): int
    {
        if (! filter_var(config('bakas.notifications.email_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return 0;
        }

        $queued = 0;

        foreach ($this->forUser($user)['items'] as $item) {
            if (! $item['is_unread']) {
                continue;
            }

            Mail::to($user->email)->queue(new NotificationEmail(
                $item['title'],
                $item['detail'],
                $item['url'],
                $item['occurred_at_utc'],
            ));

            $queued++;

            if ($queued >= 5) {
                break;
            }
        }

        return $queued;
    }

    private function lastSeenString(User $user): ?string
    {
        $value = DB::table('users')
            ->where('user_id', $user->user_id)
            ->value('notifications_last_seen_at_utc');

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return Carbon::parse((string) $value, 'UTC')->format('Y-m-d H:i:s.v');
    }

    /**
     * @param  array<int, mixed>  $bindings
     */
    private function countUnread(string $unionSql, array $bindings, ?string $lastSeen): int
    {
        if ($lastSeen === null) {
            $row = DB::selectOne("SELECT COUNT(*) AS c FROM ({$unionSql}) AS events", $bindings);

            return (int) ($row->c ?? 0);
        }

        $row = DB::selectOne(
            "SELECT COUNT(*) AS c FROM ({$unionSql}) AS events WHERE occurred_at_utc > ?",
            [...$bindings, $lastSeen]
        );

        return (int) ($row->c ?? 0);
    }

    /**
     * Build the UNION ALL of derived events for this user.
     *
     * Columns: event_key, occurred_at_utc (CONVERT 121, lexicographically
     * sortable), sort_id, subject_code, section_code, term_code, extra,
     * url_kind, url_id.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function eventUnion(User $user): array
    {
        $userId = (int) $user->user_id;
        $role = (string) $user->role_code;
        $departmentId = $user->department_id !== null ? (int) $user->department_id : null;

        $branches = [];
        $bindings = [];

        // 1) Pending decisions for the currently authorized approver step.
        $pendingWhere = '1 = 0';
        $pendingUrlKind = "'none'";
        $pendingBindings = [];

        if ($role === 'PROGRAM_HEAD') {
            $pendingWhere = "r.route_type = 'PRE_DEADLINE' AND r.request_status = 'PENDING'"
                .' AND (s.program_head_user_id = ? OR (s.program_head_user_id IS NULL AND ? IS NOT NULL AND s.department_id = ?))';
            $pendingBindings = [$userId, $departmentId, $departmentId];
            $pendingUrlKind = "CASE WHEN s.program_head_user_id IS NULL THEN 'queue_ph' ELSE 'show' END";
        } elseif ($role === 'COLLEGE_DEAN') {
            $pendingWhere = "r.route_type = 'PRE_DEADLINE' AND r.request_status = 'RECOMMENDED'"
                .' AND (s.college_dean_user_id = ? OR (s.college_dean_user_id IS NULL AND ? IS NOT NULL AND s.department_id = ?))';
            $pendingBindings = [$userId, $departmentId, $departmentId];
            $pendingUrlKind = "CASE WHEN s.college_dean_user_id IS NULL THEN 'queue_dean' ELSE 'show' END";
        } elseif ($role === 'VPAA') {
            $pendingWhere = "r.route_type = 'POST_DEADLINE' AND r.request_status = 'PENDING'";
            $pendingUrlKind = "'show'";
        } elseif ($role === 'REGISTRAR') {
            $pendingWhere = "r.request_status = 'APPROVED'";
            // Registrar applies approved corrections from the Approved
            // corrections queue, so the notification points at the queue
            // instead of the read-only request detail page.
            $pendingUrlKind = "'approved_queue'";
        }

        $branches[] = "SELECT 'pending_decision' AS event_key,
                CONVERT(VARCHAR(30), CASE WHEN r.request_status = 'RECOMMENDED'
                    THEN COALESCE((SELECT MAX(a.decided_at_utc) FROM dbo.grade_change_approvals AS a WHERE a.change_request_id = r.change_request_id), r.requested_at_utc)
                    ELSE r.requested_at_utc END, 121) AS occurred_at_utc,
                r.change_request_id AS sort_id,
                sub.subject_code AS subject_code, s.section_code AS section_code, t.term_code AS term_code,
                r.request_status AS extra,
                {$pendingUrlKind} AS url_kind,
                r.change_request_id AS url_id
             FROM dbo.grade_change_requests AS r
             INNER JOIN dbo.grade_entries AS ge ON ge.grade_entry_id = r.grade_entry_id
             INNER JOIN dbo.enrollments AS e ON e.enrollment_id = ge.enrollment_id
             INNER JOIN dbo.class_sections AS s ON s.section_id = e.section_id
             INNER JOIN dbo.subjects AS sub ON sub.subject_id = s.subject_id
             INNER JOIN dbo.academic_terms AS t ON t.term_id = s.term_id
             WHERE {$pendingWhere}";
        $bindings = [...$bindings, ...$pendingBindings];

        // 2) Submission recorded (audit SHEET_SUBMITTED): instructor + Registrar.
        $branches[] = "SELECT 'submission_recorded' AS event_key,
                CONVERT(VARCHAR(30), a.occurred_at_utc, 121) AS occurred_at_utc,
                a.audit_log_id AS sort_id,
                sub.subject_code AS subject_code, s.section_code AS section_code, t.term_code AS term_code,
                JSON_VALUE(a.details_json, '$.submitted_count') AS extra,
                'submission' AS url_kind,
                s.section_id AS url_id
             FROM dbo.audit_logs AS a
             INNER JOIN dbo.class_sections AS s ON s.section_id = TRY_CAST(a.target_id AS BIGINT)
             INNER JOIN dbo.subjects AS sub ON sub.subject_id = s.subject_id
             INNER JOIN dbo.academic_terms AS t ON t.term_id = s.term_id
             WHERE a.event_category = 'GRADE' AND a.event_name = 'SHEET_SUBMITTED' AND a.result = 'SUCCESS'
               AND a.target_type = 'class_sections'
               AND (? = 'REGISTRAR' OR a.actor_user_id = ?)";
        $bindings[] = $role;
        $bindings[] = $userId;

        // 3a) Correction decided (approvals table is authoritative): requester + decider.
        $branches[] = "SELECT 'correction_decided' AS event_key,
                CONVERT(VARCHAR(30), ap.decided_at_utc, 121) AS occurred_at_utc,
                ap.approval_id AS sort_id,
                sub.subject_code AS subject_code, s.section_code AS section_code, t.term_code AS term_code,
                ap.decision AS extra,
                'show' AS url_kind,
                r.change_request_id AS url_id
             FROM dbo.grade_change_approvals AS ap
             INNER JOIN dbo.grade_change_requests AS r ON r.change_request_id = ap.change_request_id
             INNER JOIN dbo.grade_entries AS ge ON ge.grade_entry_id = r.grade_entry_id
             INNER JOIN dbo.enrollments AS e ON e.enrollment_id = ge.enrollment_id
             INNER JOIN dbo.class_sections AS s ON s.section_id = e.section_id
             INNER JOIN dbo.subjects AS sub ON sub.subject_id = s.subject_id
             INNER JOIN dbo.academic_terms AS t ON t.term_id = s.term_id
             WHERE (r.requested_by = ? OR ap.decided_by = ?)";
        $bindings[] = $userId;
        $bindings[] = $userId;

        // 3b) Correction applied (audit APPROVED_CHANGE_APPLIED): requester + Registrar actor.
        $branches[] = "SELECT 'correction_decided' AS event_key,
                CONVERT(VARCHAR(30), a.occurred_at_utc, 121) AS occurred_at_utc,
                a.audit_log_id AS sort_id,
                sub.subject_code AS subject_code, s.section_code AS section_code, t.term_code AS term_code,
                a.event_name AS extra,
                'show' AS url_kind,
                r.change_request_id AS url_id
             FROM dbo.audit_logs AS a
             INNER JOIN dbo.grade_change_requests AS r ON r.change_request_id = TRY_CAST(a.target_id AS BIGINT)
             INNER JOIN dbo.grade_entries AS ge ON ge.grade_entry_id = r.grade_entry_id
             INNER JOIN dbo.enrollments AS e ON e.enrollment_id = ge.enrollment_id
             INNER JOIN dbo.class_sections AS s ON s.section_id = e.section_id
             INNER JOIN dbo.subjects AS sub ON sub.subject_id = s.subject_id
             INNER JOIN dbo.academic_terms AS t ON t.term_id = s.term_id
             WHERE a.event_category = 'CHANGE'
               AND a.event_name = 'APPROVED_CHANGE_APPLIED'
               AND a.result = 'SUCCESS' AND a.target_type = 'grade_change_requests'
               AND (r.requested_by = ? OR a.actor_user_id = ?)";
        $bindings[] = $userId;
        $bindings[] = $userId;

        // 4) Slip issued/revoked (audit): student + acting Registrar.
        $branches[] = "SELECT CASE WHEN a.event_name = 'SLIP_ISSUED' THEN 'slip_issued' ELSE 'slip_revoked' END AS event_key,
                CONVERT(VARCHAR(30), a.occurred_at_utc, 121) AS occurred_at_utc,
                a.audit_log_id AS sort_id,
                NULL AS subject_code, NULL AS section_code, t.term_code AS term_code,
                CAST(gs.grade_slip_id AS VARCHAR(30)) AS extra,
                'slips' AS url_kind,
                gs.grade_slip_id AS url_id
             FROM dbo.audit_logs AS a
             INNER JOIN dbo.grade_slips AS gs ON gs.grade_slip_id = TRY_CAST(a.target_id AS BIGINT)
             INNER JOIN dbo.academic_terms AS t ON t.term_id = gs.term_id
             WHERE a.event_category = 'SLIP'
               AND a.event_name IN ('SLIP_ISSUED', 'SLIP_REVOKED')
               AND a.result = 'SUCCESS' AND a.target_type = 'grade_slips'
               AND (gs.student_user_id = ? OR a.actor_user_id = ?)";
        $bindings[] = $userId;
        $bindings[] = $userId;

        // 5) Slip superseded: supersession by reissue writes no ledger/audit
        //    supersede event (only grade-change application does), so derive
        //    from SUPERSEDED slip rows timestamped by the superseding slip.
        $branches[] = "SELECT 'slip_superseded' AS event_key,
                CONVERT(VARCHAR(30), COALESCE((SELECT MIN(n.issued_at_utc) FROM dbo.grade_slips AS n WHERE n.student_user_id = gs.student_user_id AND n.term_id = gs.term_id AND n.version_no > gs.version_no), gs.issued_at_utc), 121) AS occurred_at_utc,
                gs.grade_slip_id AS sort_id,
                NULL AS subject_code, NULL AS section_code, t.term_code AS term_code,
                CAST(gs.grade_slip_id AS VARCHAR(30)) AS extra,
                'slips' AS url_kind,
                gs.grade_slip_id AS url_id
             FROM dbo.grade_slips AS gs
             INNER JOIN dbo.academic_terms AS t ON t.term_id = gs.term_id
             WHERE gs.slip_status = 'SUPERSEDED'
               AND (gs.student_user_id = ? OR gs.issued_by = ?)";
        $bindings[] = $userId;
        $bindings[] = $userId;

        // 6) Concern updates (audit): student owner, section instructor, assignee, actor.
        //    Creation never notifies its student author; updates notify the student.
        $branches[] = "SELECT 'concern_update' AS event_key,
                CONVERT(VARCHAR(30), a.occurred_at_utc, 121) AS occurred_at_utc,
                a.audit_log_id AS sort_id,
                sub.subject_code AS subject_code, s.section_code AS section_code, t.term_code AS term_code,
                CASE WHEN a.event_name = 'TICKET_CREATED' THEN JSON_VALUE(a.details_json, '$.category') ELSE JSON_VALUE(a.details_json, '$.ticket_status') END AS extra,
                'concern' AS url_kind,
                g.ticket_id AS url_id
             FROM dbo.audit_logs AS a
             INNER JOIN dbo.grade_concern_tickets AS g ON g.ticket_id = TRY_CAST(a.target_id AS BIGINT)
             INNER JOIN dbo.enrollments AS e ON e.enrollment_id = g.enrollment_id
             INNER JOIN dbo.class_sections AS s ON s.section_id = e.section_id
             INNER JOIN dbo.subjects AS sub ON sub.subject_id = s.subject_id
             INNER JOIN dbo.academic_terms AS t ON t.term_id = s.term_id
             WHERE a.event_category = 'CONCERN'
               AND a.event_name IN ('TICKET_CREATED', 'TICKET_UPDATED')
               AND a.result = 'SUCCESS' AND a.target_type = 'grade_concern_tickets'
               AND (
                    (a.event_name = 'TICKET_CREATED' AND a.actor_user_id <> ? AND (s.instructor_user_id = ? OR g.assigned_to = ?))
                    OR (a.event_name = 'TICKET_UPDATED' AND (g.student_user_id = ? OR s.instructor_user_id = ? OR g.assigned_to = ? OR a.actor_user_id = ?))
               )";
        $bindings[] = $userId;
        $bindings[] = $userId;
        $bindings[] = $userId;
        $bindings[] = $userId;
        $bindings[] = $userId;
        $bindings[] = $userId;
        $bindings[] = $userId;

        return [implode("\n             UNION ALL\n             ", $branches), $bindings];
    }

    /**
     * @return array{key: string, title: string, detail: string, url: string, icon: string, occurred_at_utc: string, is_unread: bool}
     */
    private function present(User $user, object $row, ?string $lastSeen): array
    {
        $key = (string) $row->event_key;
        $context = trim(((string) ($row->subject_code ?? '')).' '.((string) ($row->section_code ?? '')).' - '.((string) ($row->term_code ?? '')));
        $context = trim($context, ' -');

        [$title, $detail, $icon] = match ($key) {
            'pending_decision' => [
                'Correction decision needed',
                ($context !== '' ? $context.': ' : '').'A grade-change request is awaiting your decision.',
                'gavel',
            ],
            'submission_recorded' => [
                'Grade sheet submitted',
                ($context !== '' ? $context.': ' : '').trim((string) ($row->extra ?? '')).' grade(s) submitted.'.($row->extra === null || trim((string) $row->extra) === '' ? '' : ''),
                'clipboard-check',
            ],
            'correction_decided' => [
                'Correction updated',
                ($context !== '' ? $context.': ' : '').'A grade-change update was recorded.',
                'file-check-2',
            ],
            'slip_issued' => [
                'Grade slip issued',
                'Term '.((string) ($row->term_code ?? '')).': SLIP #'.((string) ($row->extra ?? '')).' was issued.',
                'scroll-text',
            ],
            'slip_superseded' => [
                'Grade slip superseded',
                'Term '.((string) ($row->term_code ?? '')).': SLIP #'.((string) ($row->extra ?? '')).' was superseded by a newer slip.',
                'clock',
            ],
            'slip_revoked' => [
                'Grade slip revoked',
                'Term '.((string) ($row->term_code ?? '')).': SLIP #'.((string) ($row->extra ?? '')).' was revoked.',
                'ban',
            ],
            'concern_update' => [
                'Concern updated',
                ($context !== '' ? $context.': ' : '').$this->concernDetail((string) ($row->extra ?? '')),
                'message-square',
            ],
            default => ['Notification', $context, 'bell'],
        };

        if ($key === 'submission_recorded') {
            $count = trim((string) ($row->extra ?? ''));
            $detail = ($context !== '' ? $context.': ' : '')
                .($count !== '' ? $count.' grade(s) submitted.' : 'Grades submitted.');
        }

        return [
            'key' => $key,
            'title' => $title,
            'detail' => $detail,
            'url' => $this->urlFor($user, (string) $row->url_kind, (int) $row->url_id),
            'icon' => $icon,
            'occurred_at_utc' => (string) $row->occurred_at_utc,
            'is_unread' => $lastSeen === null || strcmp((string) $row->occurred_at_utc, $lastSeen) > 0,
        ];
    }

    private function concernDetail(string $extra): string
    {
        $extra = trim($extra);

        if ($extra === '') {
            return 'A grade concern was updated.';
        }

        if (in_array($extra, ['OPEN', 'IN_REVIEW', 'RESOLVED', 'CLOSED'], true)) {
            return 'Concern status: '.StatusCatalog::label('ticket_status', $extra).'.';
        }

        return 'A new grade concern was opened ('.$extra.').';
    }

    private function urlFor(User $user, string $kind, int $urlId): string
    {
        return match ($kind) {
            'show' => route('changes.show', $urlId),
            'approved_queue' => route('registrar.changes.approved'),
            'queue_ph' => route('changes.queues.program-head'),
            'queue_dean' => route('changes.queues.college-dean'),
            'submission' => $user->role_code === 'INSTRUCTOR'
                ? route('instructor.sections.gradebook', $urlId)
                : route('registrar.sections.index'),
            'slips' => $user->role_code === 'STUDENT'
                ? route('student.slips.index')
                : route('registrar.slips.index'),
            'concern' => route('concerns.show', $urlId),
            default => route('dashboard'),
        };
    }
}
