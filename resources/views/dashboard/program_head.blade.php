@include('dashboard.approval-queue', [
    'heading' => 'Pending recommendations',
    'emptyMessage' => 'No pre-deadline change requests are awaiting your recommendation.',
    'pendingLabel' => 'Pre-deadline requests awaiting your recommendation in your scope',
    'pendingCount' => $data['pending_count'],
    'requests' => $data['requests'],
    'queueRoute' => 'changes.queues.program-head',
    'queueLinkLabel' => 'Open the Program Head recommendation queue',
    'privacyNote' => 'Student names and numbers are masked in Program Head views for privacy.',
])
