<?php

namespace App\Support\Ui;

use App\Http\Controllers\ConcernController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Single server-side source for the authenticated shell navigation:
 * sidebar groups (role-filtered), command-palette commands (role-filtered),
 * page titles/breadcrumbs and avatar initials. No permission is widened here:
 * every link is a route the signed-in role already owns.
 */
class NavigationCatalog
{
    /**
     * @return array<int, array{label: string, items: array<int, array{label: string, route: string, icon: string, active: array<int, string>, active_now: bool, pending_count?: int}>}>
     */
    public static function groupsFor(User $user, ?string $currentRoute = null): array
    {
        $groups = [];

        $groups[] = [
            'label' => 'Overview',
            'items' => [
                [
                    'label' => 'Dashboard',
                    'route' => 'dashboard',
                    'icon' => 'layout-dashboard',
                    'active' => ['dashboard'],
                    'active_now' => self::matches($currentRoute, ['dashboard']),
                ],
            ],
        ];

        $roleGroup = self::roleGroup($user);
        if ($roleGroup !== null) {
            $pendingCounts = self::pendingActionCounts($user);

            foreach ($roleGroup['items'] as $index => $item) {
                $roleGroup['items'][$index]['active_now'] = self::matches($currentRoute, $item['active']);
                $roleGroup['items'][$index]['pending_count'] = $pendingCounts[$item['route']] ?? 0;
            }
            $groups[] = $roleGroup;
        }

        $groups[] = [
            'label' => 'Account',
            'items' => [
                [
                    'label' => 'Account security',
                    'route' => 'profile.security',
                    'icon' => 'shield-check',
                    'active' => ['profile.security', 'profile.security.*'],
                    'active_now' => self::matches($currentRoute, ['profile.security', 'profile.security.*']),
                ],
            ],
        ];

        return $groups;
    }

    /**
     * @return array{label: string, items: array<int, array{label: string, route: string, icon: string, active: array<int, string>}>}|null
     */
    private static function roleGroup(User $user): ?array
    {
        return match ($user->role_code) {
            'ADMINISTRATOR' => [
                'label' => 'Administration',
                'items' => [
                    ['label' => 'Users', 'route' => 'admin.users.index', 'icon' => 'users', 'active' => ['admin.users.*']],
                ],
            ],
            'REGISTRAR' => [
                'label' => 'Registrar workspace',
                'items' => [
                    ['label' => 'Departments', 'route' => 'registrar.departments.index', 'icon' => 'building-2', 'active' => ['registrar.departments.*']],
                    ['label' => 'Terms', 'route' => 'registrar.terms.index', 'icon' => 'calendar-days', 'active' => ['registrar.terms.*']],
                    ['label' => 'Subjects', 'route' => 'registrar.subjects.index', 'icon' => 'book-open', 'active' => ['registrar.subjects.*']],
                    ['label' => 'Sections', 'route' => 'registrar.sections.index', 'icon' => 'layers', 'active' => ['registrar.sections.*']],
                    ['label' => 'Approved corrections', 'route' => 'registrar.changes.approved', 'icon' => 'file-check-2', 'active' => ['registrar.changes.approved']],
                    ['label' => 'Grade slips', 'route' => 'registrar.slips.index', 'icon' => 'scroll-text', 'active' => ['registrar.slips.*']],
                    ['label' => 'Concerns', 'route' => 'concerns.index', 'icon' => 'message-square', 'active' => ['concerns.index', 'concerns.show']],
                    ['label' => 'Ledger verify', 'route' => 'registrar.ledger.verify', 'icon' => 'scale', 'active' => ['registrar.ledger.verify']],
                    ['label' => 'Deadlines & INC tracker', 'route' => 'registrar.deadlines.index', 'icon' => 'calendar-clock', 'active' => ['registrar.deadlines.index']],
                ],
            ],
            'AUDITOR' => [
                'label' => 'Audit & oversight',
                'items' => [
                    ['label' => 'Ledger verify', 'route' => 'auditor.ledger.verify', 'icon' => 'scale', 'active' => ['auditor.ledger.verify']],
                    ['label' => 'Security events', 'route' => 'auditor.security-events', 'icon' => 'shield-alert', 'active' => ['auditor.security-events']],
                ],
            ],
            'INSTRUCTOR' => [
                'label' => 'Instructor workspace',
                'items' => [
                    ['label' => 'My sections', 'route' => 'instructor.sections.index', 'icon' => 'graduation-cap', 'active' => ['instructor.sections.*', 'instructor.formula-versions.*', 'instructor.grade-entries.*']],
                    ['label' => 'Concerns', 'route' => 'concerns.index', 'icon' => 'message-square', 'active' => ['concerns.index', 'concerns.show']],
                    ['label' => 'Deadlines & INC tracker', 'route' => 'instructor.deadlines.index', 'icon' => 'calendar-clock', 'active' => ['instructor.deadlines.index']],
                ],
            ],
            'STUDENT' => [
                'label' => 'Student workspace',
                'items' => [
                    ['label' => 'My grades', 'route' => 'student.grades.index', 'icon' => 'graduation-cap', 'active' => ['student.grades.*']],
                    ['label' => 'Concerns', 'route' => 'student.concerns.index', 'icon' => 'message-square', 'active' => ['student.concerns.*', 'concerns.show']],
                    ['label' => 'My slips', 'route' => 'student.slips.index', 'icon' => 'receipt-text', 'active' => ['student.slips.*']],
                    ['label' => 'Deadlines & INC', 'route' => 'student.deadlines.index', 'icon' => 'calendar-clock', 'active' => ['student.deadlines.index']],
                ],
            ],
            'PROGRAM_HEAD' => [
                'label' => 'Approvals',
                'items' => [
                    ['label' => 'Recommendations', 'route' => 'changes.queues.program-head', 'icon' => 'list-checks', 'active' => ['changes.queues.program-head']],
                    ['label' => 'Concerns', 'route' => 'concerns.index', 'icon' => 'message-square', 'active' => ['concerns.index', 'concerns.show']],
                ],
            ],
            'COLLEGE_DEAN' => [
                'label' => 'Approvals',
                'items' => [
                    ['label' => 'Change approvals', 'route' => 'changes.queues.college-dean', 'icon' => 'badge-check', 'active' => ['changes.queues.college-dean']],
                    ['label' => 'Attendance exemptions', 'route' => 'changes.queues.attendance-exemptions', 'icon' => 'calendar-clock', 'active' => ['changes.queues.attendance-exemptions']],
                    ['label' => 'Concerns', 'route' => 'concerns.index', 'icon' => 'message-square', 'active' => ['concerns.index', 'concerns.show']],
                ],
            ],
            'VPAA' => [
                'label' => 'Approvals',
                'items' => [
                    ['label' => 'Post-deadline decisions', 'route' => 'changes.queues.vpaa', 'icon' => 'gavel', 'active' => ['changes.queues.vpaa']],
                ],
            ],
            default => null,
        };
    }

    /**
     * Pending-action counts for the role's decision queues. Only actionable
     * queue routes with a positive count are returned, so a zero count never
     * renders a nav badge. Scoping mirrors ChangeQueueController exactly.
     *
     * @return array<string, int>
     */
    private static function pendingActionCounts(User $user): array
    {
        $counts = match ($user->role_code) {
            'REGISTRAR' => [
                'registrar.changes.approved' => DB::table('grade_change_requests')
                    ->where('request_status', 'APPROVED')
                    ->count(),
                'concerns.index' => self::pendingConcernCount($user),
            ],
            'INSTRUCTOR' => [
                'concerns.index' => self::pendingConcernCount($user),
            ],
            'PROGRAM_HEAD' => [
                'changes.queues.program-head' => self::preDeadlineQueueCount($user, 'program_head_user_id', 'PENDING'),
                'concerns.index' => self::pendingConcernCount($user),
            ],
            'COLLEGE_DEAN' => [
                'changes.queues.college-dean' => self::preDeadlineQueueCount($user, 'college_dean_user_id', 'RECOMMENDED'),
                'changes.queues.attendance-exemptions' => DB::table('enrollments as e')
                    ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
                    ->where('e.attendance_exemption_status', 'REQUESTED')
                    ->where(function ($query) use ($user): void {
                        $query->where('s.college_dean_user_id', $user->user_id)
                            ->orWhere(function ($fallback) use ($user): void {
                                $fallback->whereNull('s.college_dean_user_id')
                                    ->where('s.department_id', $user->department_id);
                            });
                    })
                    ->count(),
                'concerns.index' => self::pendingConcernCount($user),
            ],
            'VPAA' => [
                'changes.queues.vpaa' => DB::table('grade_change_requests')
                    ->where('route_type', 'POST_DEADLINE')
                    ->where('request_status', 'PENDING')
                    ->count(),
            ],
            default => [],
        };

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    private static function pendingConcernCount(User $user): int
    {
        $query = DB::table('grade_concern_tickets as g')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'g.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->whereIn('g.ticket_status', ['OPEN', 'IN_REVIEW']);

        ConcernController::scopeQuery($query, $user);

        return $query->count();
    }

    private static function preDeadlineQueueCount(User $user, string $approverColumn, string $status): int
    {
        return DB::table('grade_change_requests as r')
            ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->where('r.route_type', 'PRE_DEADLINE')
            ->where('r.request_status', $status)
            ->where(function ($query) use ($user, $approverColumn): void {
                $query->where('s.'.$approverColumn, $user->user_id)
                    ->orWhere(function ($fallback) use ($user, $approverColumn): void {
                        $fallback->whereNull('s.'.$approverColumn)
                            ->where('s.department_id', $user->department_id);
                    });
            })
            ->count();
    }

    /**
     * @param  array<int, array{label: string, items: array<int, array{label: string, route: string, icon: string, active: array<int, string>, active_now: bool, pending_count?: int}>}>|null  $groups
     * @return array<int, array{label: string, route: string, icon: string, group: string, keywords: string}>
     */
    public static function paletteCommands(User $user, ?array $groups = null): array
    {
        $commands = [];

        foreach ($groups ?? self::groupsFor($user) as $group) {
            foreach ($group['items'] as $item) {
                $commands[] = [
                    'label' => $item['label'],
                    'route' => $item['route'],
                    'icon' => $item['icon'],
                    'group' => $group['label'],
                    'keywords' => $item['label'].' '.$group['label'],
                ];
            }
        }

        if ($user->role_code === 'ADMINISTRATOR') {
            $commands[] = [
                'label' => 'Create user account',
                'route' => 'admin.users.create',
                'icon' => 'user-plus',
                'group' => 'Administration',
                'keywords' => 'create user account new provision',
            ];
        }

        if ($user->role_code === 'INSTRUCTOR') {
            $commands[] = [
                'label' => 'Review and submit grade sheets',
                'route' => 'instructor.sections.index',
                'icon' => 'clipboard-check',
                'group' => 'Instructor workspace',
                'keywords' => 'review submit attest grade sheet',
            ];
        }

        $commands[] = [
            'label' => 'Notifications',
            'route' => 'notifications.index',
            'icon' => 'bell',
            'group' => 'Overview',
            'keywords' => 'notifications unread bell alerts',
        ];

        return $commands;
    }

    /**
     * @return array{title: string, breadcrumbs: array<int, array{label: string, url: string|null}>, back: array{label: string, url: string}|null}
     */
    public static function pageMeta(Request $request): array
    {
        $route = $request->route()?->getName();
        $title = self::titleForRoute($route);
        $user = $request->user();
        $parent = self::parentForRoute($route, $user);

        if ($title === 'Dashboard') {
            $breadcrumbs = [['label' => 'Home', 'url' => null]];
            $back = null;
        } else {
            $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')]];
            if ($parent !== null) {
                $breadcrumbs[] = ['label' => $parent['label'], 'url' => $parent['url']];
            }
            $breadcrumbs[] = ['label' => $title, 'url' => null];
            $back = $parent;
        }

        return ['title' => $title, 'breadcrumbs' => $breadcrumbs, 'back' => $back];
    }

    /**
     * Role-aware parent link for detail pages (top Back link + middle breadcrumb).
     *
     * @return array{label: string, url: string}|null
     */
    private static function parentForRoute(?string $route, ?User $user): ?array
    {
        if ($route === null) {
            return null;
        }

        $role = $user?->role_code;

        return match ($route) {
            'admin.users.create',
            'admin.users.show',
            'admin.users.update',
            'admin.users.mfa-reset' => ['label' => 'Users', 'url' => route('admin.users.index')],
            'registrar.sections.enrollments',
            'registrar.sections.enrollments.update' => ['label' => 'Sections', 'url' => route('registrar.sections.index')],
            'instructor.sections.gradebook',
            'instructor.sections.attendance.index',
            'instructor.sections.formulas.index',
            'instructor.sections.submit.review' => ['label' => 'My sections', 'url' => route('instructor.sections.index')],
            'student.grades.history' => ['label' => 'My grades', 'url' => route('student.grades.index')],
            'concerns.show' => $role === 'STUDENT'
                ? ['label' => 'My concerns', 'url' => route('student.concerns.index')]
                : (in_array($role, ConcernController::STAFF_LIST_ROLES, true)
                    ? ['label' => 'Concerns', 'url' => route('concerns.index')]
                    : ['label' => 'Dashboard', 'url' => route('dashboard')]),
            'changes.show' => match ($role) {
                'PROGRAM_HEAD' => ['label' => 'Recommendations', 'url' => route('changes.queues.program-head')],
                'COLLEGE_DEAN' => ['label' => 'Change approvals', 'url' => route('changes.queues.college-dean')],
                'VPAA' => ['label' => 'Post-deadline decisions', 'url' => route('changes.queues.vpaa')],
                'REGISTRAR' => ['label' => 'Approved corrections', 'url' => route('registrar.changes.approved')],
                'INSTRUCTOR' => ['label' => 'My sections', 'url' => route('instructor.sections.index')],
                default => ['label' => 'Dashboard', 'url' => route('dashboard')],
            },
            default => null,
        };
    }

    private static function titleForRoute(?string $route): string
    {
        if ($route === null || $route === 'dashboard') {
            return 'Dashboard';
        }

        $exact = [
            'profile.security' => 'Account security',
            'notifications.index' => 'Notifications',
            'dashboard' => 'Dashboard',
            'admin.users.index' => 'Users',
            'admin.users.create' => 'Create user account',
            'admin.users.show' => 'User account',
            'admin.users.update' => 'User account',
            'admin.users.mfa-reset' => 'User account',
            'registrar.departments.index' => 'Departments',
            'registrar.terms.index' => 'Terms',
            'registrar.subjects.index' => 'Subjects',
            'registrar.sections.index' => 'Sections',
            'registrar.sections.enrollments' => 'Section roster',
            'registrar.sections.enrollments.update' => 'Section roster',
            'registrar.changes.approved' => 'Approved corrections',
            'registrar.slips.index' => 'Grade slips',
            'registrar.slips.issue' => 'Grade slips',
            'registrar.ledger.verify' => 'Ledger verify',
            'registrar.deadlines.index' => 'Deadlines & INC tracker',
            'auditor.ledger.verify' => 'Ledger verify',
            'auditor.security-events' => 'Security events',
            'instructor.sections.index' => 'My sections',
            'instructor.sections.gradebook' => 'Gradebook',
            'instructor.sections.attendance.index' => 'Attendance',
            'instructor.sections.formulas.index' => 'Grade formulas',
            'instructor.sections.submit.review' => 'Review grade sheet',
            'instructor.deadlines.index' => 'Deadlines & INC tracker',
            'changes.queues.program-head' => 'Recommendations',
            'changes.queues.college-dean' => 'Change approvals',
            'changes.queues.attendance-exemptions' => 'Attendance exemptions',
            'changes.queues.vpaa' => 'Post-deadline decisions',
            'changes.show' => 'Change request',
            'concerns.index' => 'Concerns',
            'concerns.show' => 'Concern ticket',
            'student.grades.index' => 'My grades',
            'student.grades.history' => 'Grade history',
            'student.concerns.index' => 'Concerns',
            'student.slips.index' => 'My slips',
            'student.deadlines.index' => 'Deadlines & INC',
        ];

        if (isset($exact[$route])) {
            return $exact[$route];
        }

        $prefixes = [
            'profile.security.' => 'Account security',
            'instructor.sections.' => 'My sections',
            'student.grades.' => 'My grades',
            'student.slips.' => 'My slips',
            'registrar.slips.' => 'Grade slips',
        ];

        foreach ($prefixes as $prefix => $title) {
            if (str_starts_with($route, $prefix)) {
                return $title;
            }
        }

        return 'Dashboard';
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        if ($parts === []) {
            return 'BK';
        }

        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1));
    }

    /**
     * @param  array<int, string>  $patterns
     */
    private static function matches(?string $currentRoute, array $patterns): bool
    {
        if ($currentRoute === null) {
            return false;
        }

        foreach ($patterns as $pattern) {
            if ($pattern === $currentRoute) {
                return true;
            }

            if (str_ends_with($pattern, '.*')) {
                $prefix = substr($pattern, 0, -1);
                if (str_starts_with($currentRoute, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }
}
