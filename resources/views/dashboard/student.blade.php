<section class="panel">
    <h2>My submitted grades</h2>

    @if ($data['grade_count'] === 0)
        <p>No submitted grades are available yet.</p>
    @else
        <p>Submitted or final grade entries: <strong>{{ $data['grade_count'] }}</strong>.</p>

        <table>
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <th scope="col">Term</th>
                    <th scope="col">Section</th>
                    <th scope="col">State</th>
                    <th scope="col">Mark</th>
                    <th scope="col">Normalized %</th>
                    <th scope="col">SEAIT Grade</th>
                    <th scope="col">History</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['grades'] as $entry)
                    <tr>
                        <td>{{ $entry->subject_code }} — {{ $entry->subject_title }}</td>
                        <td>{{ $entry->term_code }}</td>
                        <td>{{ $entry->section_code }}</td>
                        <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                        <td><x-status-badge kind="mark_type" :value="$entry->mark_type" /></td>
                        <td>{{ $entry->percentage_normalized ?? '—' }}</td>
                        <td>{{ $entry->seait_grade ?? '—' }}</td>
                        <td><a href="{{ route('student.grades.history', $entry->grade_entry_id) }}">History</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="note">INC/DR are academic marks and store no numeric percentage or grade.</p>
    @endif

    <p class="note">
        <a href="{{ route('student.grades.index') }}">Open my grades</a>
        · <a href="{{ route('student.deadlines.index') }}">Deadlines and INC tracker</a>
    </p>
</section>

<section class="panel">
    <h2>My grade slips</h2>

    @if ($data['slip_count'] === 0)
        <p>No grade slips have been issued to you yet.</p>
    @else
        <p>Grade slips issued: <strong>{{ $data['slip_count'] }}</strong>.</p>

        <table>
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col">Version</th>
                    <th scope="col">Status</th>
                    <th scope="col">Issued (UTC)</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['slips'] as $slip)
                    <tr>
                        <td>{{ $slip->term_code }}</td>
                        <td>{{ $slip->version_no }}</td>
                        <td><x-status-badge kind="slip_status" :value="$slip->slip_status" /></td>
                        <td>{{ $slip->issued_at_utc }}</td>
                        <td><a href="{{ route('student.slips.pdf', $slip->grade_slip_id) }}">Download PDF</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="note"><a href="{{ route('student.slips.index') }}">Open my slips</a></p>
</section>
