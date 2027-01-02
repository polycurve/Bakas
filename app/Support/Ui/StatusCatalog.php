<?php

namespace App\Support\Ui;

/**
 * Human-readable labels and visual tones for raw database enums.
 *
 * Views never print raw enum codes: they render labels through the
 * StatusBadge component (or label() where a badge would be too heavy).
 * Unknown codes fall back to sentence case so a new enum value can never
 * leak as a raw token.
 */
class StatusCatalog
{
    /**
     * @var array<string, array<string, string>>
     */
    private const LABELS = [
        'role' => [
            'INSTRUCTOR' => 'Instructor',
            'PROGRAM_HEAD' => 'Program Head',
            'COLLEGE_DEAN' => 'College Dean',
            'VPAA' => 'Vice President for Academic Affairs',
            'REGISTRAR' => 'Registrar',
            'STUDENT' => 'Student',
            'ADMINISTRATOR' => 'Administrator',
            'AUDITOR' => 'Auditor',
        ],
        'route' => [
            'PRE_DEADLINE' => 'Pre-deadline',
            'POST_DEADLINE' => 'Post-deadline',
        ],
        'change_status' => [
            'PENDING' => 'Pending',
            'RECOMMENDED' => 'Recommended',
            'APPROVED' => 'Approved',
            'REJECTED' => 'Rejected',
            'APPLIED' => 'Applied',
            'EXPIRED' => 'Expired',
            'CANCELLED' => 'Cancelled',
        ],
        'decision' => [
            'RECOMMEND' => 'Recommended',
            'APPROVE' => 'Approved',
            'REJECT' => 'Rejected',
        ],
        'decision_option' => [
            'RECOMMEND' => 'Recommend',
            'APPROVE' => 'Approve',
            'REJECT' => 'Reject',
        ],
        'mark_type' => [
            'NUMERIC' => 'Numeric',
            'INC' => 'INC',
            'DR' => 'DR',
        ],
        'entry_state' => [
            'DRAFT' => 'Draft',
            'SUBMITTED' => 'Submitted',
            'FINAL' => 'Final',
            'VOIDED' => 'Voided',
        ],
        'grade_sheet_state' => [
            'NOT_STARTED' => 'Not started',
            'DRAFT' => 'In draft',
            'SUBMITTED_LOCKED' => 'Submitted (locked)',
        ],
        'slip_status' => [
            'VALID' => 'Valid',
            'SUPERSEDED' => 'Superseded',
            'REVOKED' => 'Revoked',
        ],
        'section_status' => [
            'DRAFT' => 'Draft',
            'OPEN' => 'Open',
            'LOCKED' => 'Locked',
            'CLOSED' => 'Closed',
        ],
        'term_status' => [
            'DRAFT' => 'Draft',
            'ACTIVE' => 'Active',
            'CLOSED' => 'Closed',
        ],
        'enrollment_status' => [
            'ENROLLED' => 'Enrolled',
            'DROPPED' => 'Dropped',
            'WITHDRAWN' => 'Withdrawn',
            'COMPLETED' => 'Completed',
        ],
        'ticket_status' => [
            'OPEN' => 'Open',
            'IN_REVIEW' => 'In review',
            'RESOLVED' => 'Resolved',
            'CLOSED' => 'Closed',
        ],
        'concern_category' => [
            'GRADE_QUERY' => 'Grade query',
            'COMPUTATION_QUERY' => 'Computation query',
            'MISSING_GRADE' => 'Missing grade',
            'OTHER' => 'Other',
        ],
        'audit_category' => [
            'AUTH' => 'Authentication',
            'ACCOUNT' => 'Account',
            'SECURITY' => 'Security',
        ],
        'audit_result' => [
            'SUCCESS' => 'Success',
            'FAILURE' => 'Failure',
            'DENIED' => 'Denied',
            'ERROR' => 'Error',
        ],
        'target_type' => [
            'users' => 'User',
            'grade_entry' => 'Grade entry',
            'grade_change_request' => 'Grade change request',
            'grade_slip' => 'Grade slip',
            'class_sections' => 'Class section',
            'enrollments' => 'Enrollment',
            'academic_terms' => 'Term',
            'subjects' => 'Subject',
            'academic_departments' => 'Department',
            'passkeys' => 'Passkey',
        ],
        'event_type' => [
            'GRADE_SUBMITTED' => 'Grade submitted',
            'GRADE_CHANGE_APPROVED' => 'Grade change approved',
            'GRADE_CHANGE_APPLIED' => 'Grade change applied',
            'SLIP_ISSUED' => 'Slip issued',
            'SLIP_REVOKED' => 'Slip revoked',
            'SLIP_SUPERSEDED' => 'Slip superseded',
        ],
        'reason_code' => [
            'COMPUTATION_ERROR' => 'Computation error',
            'MISSING_COMPONENT' => 'Missing component',
            'CLERICAL_ERROR' => 'Clerical error',
            'OTHER' => 'Other',
        ],
        'deadline_status' => [
            'Open' => 'Open',
            'Due within 7 days' => 'Due within 7 days',
            'Past deadline' => 'Past deadline',
        ],
        'active' => [
            'ACTIVE' => 'Active',
            'INACTIVE' => 'Inactive',
        ],
        'password_change' => [
            'REQUIRED' => 'Password change required',
            'NOT_REQUIRED' => 'No password change required',
        ],
        'approver_assignment' => [
            'UNASSIGNED' => 'Unassigned approver',
            'ASSIGNED' => 'Assigned approver',
        ],
        'attendance_exemption_status' => [
            'NONE' => 'None',
            'REQUESTED' => 'Exemption requested',
            'APPROVED' => 'Exempted (Dean)',
            'REJECTED' => 'Exemption rejected',
        ],
    ];

    /**
     * @var array<string, array<string, string>>
     */
    private const TONES = [
        'route' => [
            'PRE_DEADLINE' => 'info',
            'POST_DEADLINE' => 'warning',
        ],
        'change_status' => [
            'PENDING' => 'warning',
            'RECOMMENDED' => 'info',
            'APPROVED' => 'success',
            'REJECTED' => 'danger',
            'APPLIED' => 'success',
            'EXPIRED' => 'neutral',
            'CANCELLED' => 'neutral',
        ],
        'decision' => [
            'RECOMMEND' => 'info',
            'APPROVE' => 'success',
            'REJECT' => 'danger',
        ],
        'mark_type' => [
            'NUMERIC' => 'info',
            'INC' => 'warning',
            'DR' => 'warning',
        ],
        'entry_state' => [
            'DRAFT' => 'neutral',
            'SUBMITTED' => 'info',
            'FINAL' => 'success',
            'VOIDED' => 'danger',
        ],
        'grade_sheet_state' => [
            'NOT_STARTED' => 'neutral',
            'DRAFT' => 'warning',
            'SUBMITTED_LOCKED' => 'info',
        ],
        'slip_status' => [
            'VALID' => 'success',
            'SUPERSEDED' => 'warning',
            'REVOKED' => 'danger',
        ],
        'section_status' => [
            'DRAFT' => 'neutral',
            'OPEN' => 'success',
            'LOCKED' => 'info',
            'CLOSED' => 'neutral',
        ],
        'term_status' => [
            'DRAFT' => 'neutral',
            'ACTIVE' => 'success',
            'CLOSED' => 'neutral',
        ],
        'enrollment_status' => [
            'ENROLLED' => 'success',
            'DROPPED' => 'danger',
            'WITHDRAWN' => 'warning',
            'COMPLETED' => 'info',
        ],
        'ticket_status' => [
            'OPEN' => 'warning',
            'IN_REVIEW' => 'info',
            'RESOLVED' => 'success',
            'CLOSED' => 'neutral',
        ],
        'audit_result' => [
            'SUCCESS' => 'success',
            'FAILURE' => 'danger',
            'DENIED' => 'danger',
            'ERROR' => 'danger',
        ],
        'deadline_status' => [
            'Open' => 'success',
            'Due within 7 days' => 'warning',
            'Past deadline' => 'danger',
        ],
        'active' => [
            'ACTIVE' => 'success',
            'INACTIVE' => 'neutral',
        ],
        'password_change' => [
            'REQUIRED' => 'warning',
            'NOT_REQUIRED' => 'neutral',
        ],
        'approver_assignment' => [
            'UNASSIGNED' => 'warning',
            'ASSIGNED' => 'success',
        ],
        'attendance_exemption_status' => [
            'NONE' => 'neutral',
            'REQUESTED' => 'warning',
            'APPROVED' => 'success',
            'REJECTED' => 'danger',
        ],
    ];

    public static function label(string $kind, ?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '—';
        }

        $value = trim($value);
        $map = self::LABELS[$kind] ?? [];

        if (isset($map[$value])) {
            return $map[$value];
        }

        return self::humanize($value);
    }

    public static function tone(string $kind, ?string $value): string
    {
        if ($value === null) {
            return 'neutral';
        }

        $map = self::TONES[$kind] ?? [];

        return $map[trim($value)] ?? 'neutral';
    }

    private static function humanize(string $value): string
    {
        $text = strtolower(str_replace('_', ' ', trim($value)));
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return ucfirst($text);
    }
}
