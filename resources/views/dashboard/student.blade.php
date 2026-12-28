<section class="panel" aria-labelledby="student-grades-heading">
    <h2 id="student-grades-heading">My submitted grades</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="20" /></span>
            <span class="stat-value">{{ $data['grade_count'] }}</span>
            <span class="stat-label">Submitted grades</span>
            <span class="stat-context">Submitted or final entries only</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="receipt-text" :size="20" /></span>
            <span class="stat-value">{{ $data['slip_count'] }}</span>
            <span class="stat-label">Grade slips issued</span>
            <span class="stat-context">Signed slips issued to you</span>
        </li>
    </ul>

    <div class="dash-actions">
        <a class="btn-primary" data-primary-action href="{{ route('student.grades.index') }}"><x-icon name="graduation-cap" :size="16" />Open my grades</a>
        <a class="btn-secondary" href="{{ route('student.deadlines.index') }}"><x-icon name="calendar-clock" :size="16" />Deadlines and INC tracker</a>
    </div>

    @if ($data['grade_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="24" /></span>
            <div>
                <p class="empty-title">No submitted grades are available yet.</p>
                <p class="note">Submitted grades will appear here once your instructor completes submission.</p>
            </div>
        </div>
    @else
        <p>Submitted or final grade entries: <strong>{{ $data['grade_count'] }}</strong>.</p>

        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <th scope="col">Term</th>
                    <th scope="col">Section</th>
                    <th scope="col">State</th>
                    <th scope="col">Mark</th>
                    <th scope="col" class="col-num">Normalized %</th>
                    <th scope="col" class="col-num">SEAIT Grade</th>
                    <th scope="col" class="actions-col">History</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['grades'] as $entry)
                    <tr>
                        <td class="col-title" title="{{ $entry->subject_code }} — {{ $entry->subject_title }}">{{ $entry->subject_code }} — {{ $entry->subject_title }}</td>
                        <td class="col-nowrap">{{ $entry->term_code }}</td>
                        <td class="col-nowrap">{{ $entry->section_code }}</td>
                        <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                        <td><x-status-badge kind="mark_type" :value="$entry->mark_type" /></td>
                        <td class="col-num">{{ \App\Support\Ui\NumberFormat::normalizedPercent($entry->percentage_normalized) }}</td>
                        <td class="col-num">{{ \App\Support\Ui\NumberFormat::grade($entry->seait_grade) }}</td>
                        <td class="actions-cell"><a href="{{ route('student.grades.history', $entry->grade_entry_id) }}">History</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        <p class="note">INC/DR are academic marks and store no numeric percentage or grade.</p>
    @endif
</section>

<section class="panel" aria-labelledby="student-slips-heading">
    <h2 id="student-slips-heading">My grade slips</h2>

    @if ($data['slip_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="receipt-text" :size="24" /></span>
            <div>
                <p class="empty-title">No grade slips have been issued to you yet.</p>
                <p class="note">The Registrar issues signed grade slips for a term.</p>
            </div>
        </div>
    @else
        <p>Grade slips issued: <strong>{{ $data['slip_count'] }}</strong>.</p>

        @include('partials.timezone-note')
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col" class="col-num">Version</th>
                    <th scope="col">Status</th>
                    <th scope="col">Issued</th>
                    <th scope="col" class="actions-col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['slips'] as $slip)
                    <tr>
                        <td class="col-nowrap">{{ $slip->term_code }}</td>
                        <td class="col-num">{{ $slip->version_no }}</td>
                        <td><x-status-badge kind="slip_status" :value="$slip->slip_status" /></td>
                        <td class="col-nowrap"><x-human-date :value="$slip->issued_at_utc" :relative="true" /></td>
                        <td class="actions-cell"><a href="{{ route('student.slips.pdf', $slip->grade_slip_id) }}" data-no-loading>Download PDF</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

    <div class="dash-actions">
        <a class="btn-secondary" href="{{ route('student.slips.index') }}"><x-icon name="receipt-text" :size="16" />Open my slips</a>
    </div>
</section>
