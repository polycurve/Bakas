@include('dashboard.approval-queue', [
    'heading' => 'Post-deadline decisions',
    'emptyMessage' => 'No post-deadline change requests are awaiting your decision.',
    'pendingLabel' => 'Post-deadline requests awaiting your decision',
    'pendingCount' => $data['pending_count'],
    'requests' => $data['requests'],
    'queueRoute' => 'changes.queues.vpaa',
    'queueLinkLabel' => 'Open the VPAA post-deadline queue',
])
