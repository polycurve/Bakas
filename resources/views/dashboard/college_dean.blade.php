@include('dashboard.approval-queue', [
    'heading' => 'Pending approvals',
    'emptyMessage' => 'No pre-deadline change requests are awaiting your approval.',
    'pendingLabel' => 'Recommended pre-deadline requests awaiting your approval in your scope',
    'pendingCount' => $data['pending_count'],
    'requests' => $data['requests'],
    'queueRoute' => 'changes.queues.college-dean',
    'queueLinkLabel' => 'Open the College Dean approval queue',
])
