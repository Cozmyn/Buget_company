@props(['status','type'=>'normal'])
@php
$labels=['draft'=>'Draft','finalized'=>'Finalizată','partially_paid'=>'Plătită parțial','paid'=>'Plătită integral','cancelled'=>'Anulată'];
$icons=['draft'=>'file-text','finalized'=>'check-circle','partially_paid'=>'clock','paid'=>'check-circle','cancelled'=>'x-circle'];
@endphp
<span class="status-pill finance-status-{{ $status }}"><x-icon :name="$icons[$status]??'info'"/>{{ $type==='storno'?'Storno · ':'' }}{{ $labels[$status]??$status }}</span>
