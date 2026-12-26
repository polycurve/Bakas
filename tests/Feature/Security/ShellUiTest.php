<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Ui\NavigationCatalog;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Batch U-2 shell, command palette role filtering, mobile drawer markup and
 * rebuilt dashboard primary actions/stat cards.
 */
class ShellUiTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(string $role, array $attributes = []): User
    {
        $defaults = [
            'role_code' => $role,
            'display_name' => 'Shell Tester',
            'two_factor_confirmed_at' => $role === 'STUDENT' ? null : now('UTC'),
        ];

        return User::factory()->create(array_merge($defaults, $attributes));
    }

    private function dashboardAs(User $user): TestResponse
    {
        return $this->actingAs($user)->withSession($this->activeSession())->get('/dashboard');
    }

    public function test_every_role_dashboard_renders_the_shell_topbar_search_palette_user_card_and_single_active_nav_link(): void
    {
        $roles = ['ADMINISTRATOR', 'REGISTRAR', 'INSTRUCTOR', 'PROGRAM_HEAD', 'COLLEGE_DEAN', 'VPAA', 'AUDITOR', 'STUDENT'];

        foreach ($roles as $role) {
            $user = $this->makeUser($role);
            $response = $this->dashboardAs($user);
            $response->assertOk();

            $response->assertSee('class="skip-link" href="#main-content"', false);
            $response->assertSee('id="main-content"', false);
            $response->assertSee('aria-label="Main"', false);
            $response->assertSee('id="app-sidebar"', false);
            $response->assertSee('data-sidebar', false);
            $response->assertSee('data-sidebar-overlay', false);
            $response->assertSee('data-sidebar-open', false);
            $response->assertSee('aria-controls="app-sidebar"', false);
            $response->assertSee('aria-label="Open navigation"', false);
            $response->assertSee('data-sidebar-collapse', false);
            $response->assertSee('aria-label="Collapse sidebar"', false);
            $response->assertSee('aria-label="Breadcrumb"', false);
            $response->assertSee('class="topbar-search"', false);
            $response->assertSee('id="global-search"', false);
            $response->assertSee('name="q"', false);
            $response->assertSee('data-command-palette-open', false);
            $response->assertSee('aria-haspopup="dialog"', false);
            $response->assertSee('id="command-palette"', false);
            $response->assertSee('role="dialog"', false);
            $response->assertSee('aria-modal="true"', false);
            $response->assertSee('data-command-palette-input', false);
            $response->assertSee('data-command-palette-close', false);
            $response->assertSeeText('Shell Tester');
            $response->assertSee('>ST</span>', false);
            $response->assertSeeText('Account security');
            $this->assertSame(1, substr_count($response->getContent(), 'aria-current="page"'), $role);
        }
    }

    public function test_command_palette_items_are_filtered_to_pages_the_role_may_use(): void
    {
        $cases = [
            'ADMINISTRATOR' => [
                'allowed' => [route('admin.users.index'), route('admin.users.create')],
                'allowed_text' => ['Create user account'],
                'forbidden' => [route('registrar.slips.index'), route('instructor.sections.index'), route('changes.queues.vpaa'), route('student.grades.index')],
            ],
            'REGISTRAR' => [
                'allowed' => [route('registrar.departments.index'), route('registrar.slips.index'), route('registrar.changes.approved'), route('registrar.ledger.verify')],
                'allowed_text' => ['Grade slips', 'Approved corrections'],
                'forbidden' => [route('admin.users.index'), route('instructor.sections.index'), route('changes.queues.vpaa'), route('auditor.security-events')],
            ],
            'INSTRUCTOR' => [
                'allowed' => [route('instructor.sections.index'), route('instructor.deadlines.index')],
                'allowed_text' => ['Review and submit grade sheets'],
                'forbidden' => [route('admin.users.index'), route('registrar.slips.index'), route('changes.queues.program-head')],
            ],
            'PROGRAM_HEAD' => [
                'allowed' => [route('changes.queues.program-head'), route('profile.security')],
                'allowed_text' => ['Recommendations'],
                'forbidden' => [route('changes.queues.college-dean'), route('changes.queues.vpaa'), route('admin.users.index'), route('registrar.slips.index')],
            ],
            'COLLEGE_DEAN' => [
                'allowed' => [route('changes.queues.college-dean')],
                'allowed_text' => ['Change approvals'],
                'forbidden' => [route('changes.queues.program-head'), route('changes.queues.vpaa'), route('admin.users.index')],
            ],
            'VPAA' => [
                'allowed' => [route('changes.queues.vpaa')],
                'allowed_text' => ['Post-deadline decisions'],
                'forbidden' => [route('changes.queues.program-head'), route('changes.queues.college-dean'), route('admin.users.index')],
            ],
            'AUDITOR' => [
                'allowed' => [route('auditor.ledger.verify'), route('auditor.security-events')],
                'allowed_text' => ['Ledger verification', 'Security events'],
                'forbidden' => [route('admin.users.index'), route('registrar.slips.index'), route('changes.queues.vpaa')],
            ],
            'STUDENT' => [
                'allowed' => [route('student.grades.index'), route('student.concerns.index'), route('student.slips.index'), route('student.deadlines.index')],
                'allowed_text' => ['My grades', 'Concerns', 'My slips'],
                'forbidden' => [route('admin.users.index'), route('registrar.slips.index'), route('instructor.sections.index'), route('changes.queues.program-head'), route('auditor.security-events')],
            ],
        ];

        foreach ($cases as $role => $expectations) {
            $user = $this->makeUser($role);
            $response = $this->dashboardAs($user);
            $response->assertOk();
            $content = $response->getContent();

            $this->assertStringContainsString('data-command-item', $content, $role);

            foreach ($expectations['allowed'] as $url) {
                $this->assertStringContainsString($url, $content, $role.' should allow '.$url);
            }
            foreach ($expectations['allowed_text'] as $text) {
                $response->assertSeeText($text);
            }
            foreach ($expectations['forbidden'] as $url) {
                $this->assertStringNotContainsString($url, $content, $role.' must not link '.$url);
            }
        }
    }

    public function test_mobile_drawer_collapse_and_palette_js_hooks_are_present(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $response = $this->dashboardAs($instructor);
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('data-sidebar-overlay', $html);
        $this->assertStringContainsString('data-sidebar-open', $html);
        $this->assertMatchesRegularExpression('~<button type="button" class="topbar-menu" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false"~', $html);
        $this->assertMatchesRegularExpression('~data-sidebar-collapse aria-controls="app-sidebar" aria-expanded="true"~', $html);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach ([
            'data-sidebar-open',
            'data-sidebar-overlay',
            'data-sidebar-collapse',
            'nav-open',
            'localStorage',
            "event.key === 'Escape'",
            "event.key !== 'Tab'",
            'trapTab',
            'focusableWithin',
            'data-command-palette',
            'data-command-palette-input',
            'data-command-item',
            "event.key === 'ArrowDown'",
            "event.key === 'ArrowUp'",
            'event.ctrlKey',
            'event.metaKey',
        ] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach ([
            '.page-app .topbar',
            '.page-app .topbar-search',
            '.command-palette',
            '.page-app.nav-open .sidebar',
            'transform: translateX(-100%)',
            'min(288px, 86vw)',
            '.page-app .sidebar-overlay',
            '.page-app.sidebar-collapsed',
            '@media (max-width: 767px)',
            'min-height: 44px',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }

    public function test_every_role_dashboard_has_stat_cards_with_icons_and_one_primary_action(): void
    {
        $expectations = [
            'ADMINISTRATOR' => ['label' => 'Open user accounts', 'route' => route('admin.users.index')],
            'REGISTRAR' => ['label' => 'Open grade slips', 'route' => route('registrar.slips.index')],
            'INSTRUCTOR' => ['label' => 'Open my sections', 'route' => route('instructor.sections.index')],
            'PROGRAM_HEAD' => ['label' => 'Open the Program Head recommendation queue', 'route' => route('changes.queues.program-head')],
            'COLLEGE_DEAN' => ['label' => 'Open the College Dean approval queue', 'route' => route('changes.queues.college-dean')],
            'VPAA' => ['label' => 'Open the VPAA post-deadline queue', 'route' => route('changes.queues.vpaa')],
            'AUDITOR' => ['label' => 'Security events', 'route' => route('auditor.security-events')],
            'STUDENT' => ['label' => 'Open my grades', 'route' => route('student.grades.index')],
        ];

        foreach ($expectations as $role => $expected) {
            $user = $this->makeUser($role);
            $response = $this->dashboardAs($user);
            $response->assertOk();
            $content = $response->getContent();

            $this->assertStringContainsString('class="stat-grid"', $content, $role);
            $this->assertStringContainsString('class="stat-icon"', $content, $role);
            $this->assertStringContainsString('data-primary-action', $content, $role);
            $this->assertStringContainsString('class="btn-primary"', $content, $role);
            $this->assertStringContainsString($expected['route'], $content, $role);
            $response->assertSeeText($expected['label']);
            $this->assertSame(1, substr_count($content, 'data-primary-action'), $role);
        }
    }

    public function test_topbar_breadcrumbs_and_page_title_use_existing_view_titles(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $response = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');
        $response->assertOk();
        $response->assertSee('aria-label="Breadcrumb"', false);
        $response->assertSeeText('Dashboard');
        $response->assertSee('class="topbar-title">Users</span>', false);
        $response->assertSee('aria-current="location"', false);
        $response->assertSee('class="topbar-search"', false);
    }

    public function test_avatar_initials_helper(): void
    {
        $this->assertSame('DI', NavigationCatalog::initials('Demo Instructor'));
        $this->assertSame('VP', NavigationCatalog::initials('  Vice   President  '));
        $this->assertSame('MA', NavigationCatalog::initials('Madonna'));
        $this->assertSame('BK', NavigationCatalog::initials('   '));
    }
}
