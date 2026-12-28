@extends('layouts.app')

@section('title', 'Ledger verification · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Ledger verification</h1>
            <p class="page-subtitle">
                Ledger-chain verification and current-grade reconciliation are reported separately.
                A valid chain alone does not prove the current grade row was never changed.
                This page never repairs data; mismatches are evidence for an authorized investigation.
            </p>
        </div>
    </div>

    <section class="panel">
        <h2>Ledger chain</h2>
        <dl class="meta">
            <dt>Status</dt>
            <dd>{{ $report['chain']['valid'] ? 'Chain valid' : 'Chain INVALID' }}</dd>
            <dt>Events checked</dt>
            <dd>{{ $report['chain']['events_checked'] }}</dd>
            <dt>Head sequence</dt>
            <dd>{{ $report['chain']['head_sequence'] }}</dd>
            <dt>Head consistent</dt>
            <dd>{{ $report['chain']['head_consistent'] ? 'Yes' : 'No' }}</dd>
        </dl>

        @if (!empty($report['chain']['errors']))
            <div role="alert">
                <ul>
                    @foreach ($report['chain']['errors'] as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <section class="panel">
        <h2>Current-grade reconciliation</h2>
        <dl class="meta">
            <dt>Submitted entries checked</dt>
            <dd>{{ $report['reconciliation']['checked'] }}</dd>
            <dt>Mismatches</dt>
            <dd>{{ count($report['reconciliation']['mismatches']) }}</dd>
        </dl>

        @if (empty($report['reconciliation']['mismatches']))
            <p>No current-state mismatches found.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Grade entry</th>
                        <th scope="col">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['reconciliation']['mismatches'] as $mismatch)
                        <tr>
                            <td>{{ $mismatch['grade_entry_id'] }}</td>
                            <td>{{ $mismatch['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="panel">
        <h2>Slip-status reconciliation</h2>
        <dl class="meta">
            <dt>Slips checked</dt>
            <dd>{{ $report['slip_reconciliation']['checked'] }}</dd>
            <dt>Mismatches</dt>
            <dd>{{ count($report['slip_reconciliation']['mismatches']) }}</dd>
        </dl>

        @if (empty($report['slip_reconciliation']['mismatches']))
            <p>No slip-status mismatches found.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Grade slip</th>
                        <th scope="col">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['slip_reconciliation']['mismatches'] as $mismatch)
                        <tr>
                            <td>{{ $mismatch['grade_slip_id'] }}</td>
                            <td>{{ $mismatch['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
