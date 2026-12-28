@extends('layouts.app')

@section('title', 'My grade slips')

@section('content')
    <div class="page-head">
        <div>
            <h1>My grade slips</h1>
            <p class="page-subtitle">Signed grade slips issued to you per term — download the PDF to verify it anywhere.</p>
        </div>
    </div>

    @if (session('slip_verification_url'))
        <p role="status">Verification link (shown once): <code>{{ session('slip_verification_url') }}</code></p>
    @endif

    @if ($slips->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="receipt-text" :size="24" /></span>
            <div>
                <p class="empty-title">No grade slips issued yet.</p>
                <p class="note">The Registrar issues signed grade slips for a term.</p>
            </div>
        </div>
    @else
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
                @foreach ($slips as $slip)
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
@endsection
