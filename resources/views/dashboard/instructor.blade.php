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

        <table>
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Section</th>
                    <th scope="col">Status</th>
                    <th scope="col">Submission deadline (UTC)</th>
                    <th scope="col">Enrolled</th>
                    <th scope="col">Drafts</th>
                    <th scope="col">Submitted or final</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['sections'] as $section)
                    <tr>
                        <td>{{ $section->term_code }}</td>
                        <td>{{ $section->subject_code }} — {{ $section->subject_title }}</td>
                        <td>{{ $section->section_code }}</td>
                        <td><x-status-badge kind="section_status" :value="$section->section_status" /></td>
                        <td>{{ str_replace(' ', 'T', substr((string) $section->grade_submission_deadline_utc, 0, 16)) }}</td>
                        <td>{{ $section->enrolled_count }}</td>
                        <td>{{ $section->draft_count }}</td>
                        <td>{{ $section->submitted_count }}</td>
                        <td>
                            <a href="{{ route('instructor.sections.gradebook', $section->section_id) }}">Gradebook</a><br>
                            <a href="{{ route('instructor.sections.formulas.index', $section->section_id) }}">Formula</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
