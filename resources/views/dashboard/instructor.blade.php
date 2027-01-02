<section class="panel" aria-labelledby="instructor-work-heading">
    <h2 id="instructor-work-heading">My sections and grading work</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="20" /></span>
            <span class="stat-value">{{ $data['section_count'] }}</span>
            <span class="stat-label">Assigned sections</span>
            <span class="stat-context">Sections where you record grades</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="pencil" :size="20" /></span>
            <span class="stat-value">{{ $data['draft_count'] }}</span>
            <span class="stat-label">Pending drafts</span>
            <span class="stat-context">Draft entries not yet submitted</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="badge-check" :size="20" /></span>
            <span class="stat-value">{{ $data['submitted_count'] }}</span>
            <span class="stat-label">Submitted or final entries</span>
            <span class="stat-context">Sealed to the grade ledger</span>
        </li>
    </ul>

    @if ($data['section_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="24" /></span>
            <div>
                <p class="empty-title">No sections are assigned to you yet.</p>
                <p class="note">When the Registrar assigns you a class section, it will appear here with its gradebook and formula tools.</p>
            </div>
        </div>
        <div class="dash-actions">
            <a class="btn-primary" data-primary-action href="{{ route('instructor.sections.index') }}"><x-icon name="graduation-cap" :size="16" />Open my sections</a>
            <a class="btn-secondary" href="{{ route('instructor.deadlines.index') }}"><x-icon name="calendar-clock" :size="16" />Deadlines and INC tracker</a>
        </div>
    @else
        <div class="dash-actions">
            <a class="btn-primary" data-primary-action href="{{ route('instructor.sections.index') }}"><x-icon name="graduation-cap" :size="16" />Open my sections</a>
            <a class="btn-secondary" href="{{ route('instructor.deadlines.index') }}"><x-icon name="calendar-clock" :size="16" />Deadlines and INC tracker</a>
        </div>

        @include('partials.timezone-note')
        <p class="note">Section status is managed by the Registrar; Submitted or final counts reflect entries already locked to the grade ledger.</p>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Section</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="col-date">Submission deadline</th>
                    <th scope="col" class="col-num">Enrolled</th>
                    <th scope="col" class="col-num">Drafts</th>
                    <th scope="col" class="col-num">Submitted or final</th>
                    <th scope="col" class="actions-col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['sections'] as $section)
                    <tr>
                        <td class="col-nowrap">{{ $section->term_code }}</td>
                        <td class="col-title" title="{{ $section->subject_code }}: {{ $section->subject_title }}">{{ $section->subject_code }}: {{ $section->subject_title }}</td>
                        <td class="col-nowrap"><a class="table-row-link" href="{{ route('instructor.sections.gradebook', $section->section_id) }}">{{ $section->section_code }}</a></td>
                        <td><x-status-badge kind="section_status" :value="$section->section_status" /></td>
                        <td class="col-date"><x-human-date :value="$section->grade_submission_deadline_utc" :relative="true" /></td>
                        <td class="col-num">{{ $section->enrolled_count }}</td>
                        <td class="col-num">{{ $section->draft_count }}</td>
                        <td class="col-num">{{ $section->submitted_count }}</td>
                        <td class="actions-cell">
                            <x-row-actions>
                                <a class="row-menu-item" href="{{ route('instructor.sections.gradebook', $section->section_id) }}"><x-icon name="graduation-cap" :size="16" />Gradebook</a>
                                <a class="row-menu-item" href="{{ route('instructor.sections.formulas.index', $section->section_id) }}"><x-icon name="list-checks" :size="16" />Formula</a>
                            </x-row-actions>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif
</section>
