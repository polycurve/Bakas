<section class="panel">
    <h2>My sections and grading work</h2>

    @if ($data['section_count'] === 0)
        <p>No sections are assigned to you yet.</p>
    @else
        <ul class="stat-grid">
            <li class="stat-card">
                <span class="stat-value">{{ $data['section_count'] }}</span>
                <span class="stat-label">Assigned sections</span>
            </li>
            <li class="stat-card">
                <span class="stat-value">{{ $data['draft_count'] }}</span>
                <span class="stat-label">Pending drafts</span>
            </li>
            <li class="stat-card">
                <span class="stat-value">{{ $data['submitted_count'] }}</span>
                <span class="stat-label">Submitted or final entries</span>
            </li>
        </ul>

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

    <p class="note">
        <a href="{{ route('instructor.sections.index') }}">Open my sections</a>
        · <a href="{{ route('instructor.deadlines.index') }}">Deadlines and INC tracker</a>
    </p>
</section>
