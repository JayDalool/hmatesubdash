<span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ \App\Models\Ticket::STATUS_BADGES[$ticket->status] ?? 'bg-slate-100 text-slate-700' }}">{{ $ticket->statusLabel() }}</span>
<span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ \App\Models\Ticket::PRIORITY_BADGES[$ticket->priority] ?? 'bg-slate-100 text-slate-700' }}">{{ $ticket->priorityLabel() }}</span>
@if($ticket->escalated_at)
    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-600 text-white">Escalated</span>
@endif
@if($ticket->isOverdue())
    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-100 text-rose-700">Overdue</span>
@endif
