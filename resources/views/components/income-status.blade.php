@props(['record'])
@php
    $labels=\App\Domain\Income\IncomeLedger::STATUSES;
    $icons=['draft'=>'file-text','finalized'=>'check-circle','received'=>'check-circle','partially_paid'=>'clock','paid'=>'check-circle','cancelled'=>'x-circle'];
@endphp
<span @class(['status-pill','finance-status-'.$record->status,'income-status-received'=>in_array($record->status,['received','paid'])])><x-icon :name="$icons[$record->status]??'info'"/>{{ $record->document_type==='storno'?'Storno · ':'' }}{{ $record->document_type==='storno'&&$record->status==='received'?'Regularizat':($labels[$record->status]??$record->status) }}</span>
