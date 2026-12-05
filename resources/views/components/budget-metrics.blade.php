@props(['metrics'])
@php
    $money=\App\Support\MinorMoney::class;
    $labels=['within'=>'În buget','warning'=>'Atenție','overrun'=>'Depășire','no_budget'=>'Fără buget','achieved'=>'Obiectiv atins','shortfall'=>'Sub plan'];
    $state=$metrics['status'];
    $difference=$metrics['difference'];
    $usage=$metrics['utilization'];
    $progress=$usage===null?($metrics['actual']>0?100:0):max(0,min(100,$usage));
@endphp
<td data-label="Buget" class="money-cell">{{ $money::format($metrics['planned']) }}</td>
<td data-label="Realizat" class="money-cell actual">{{ $money::format($metrics['actual']) }}</td>
<td data-label="Diferență lei" @class(['money-cell','variance-negative'=>in_array($state,['overrun','shortfall']),'variance-positive'=>in_array($state,['within','achieved'])])>{{ $difference>0?'+':'' }}{{ $money::format($difference) }}</td>
<td data-label="Diferență %" class="money-cell">{{ $metrics['percent']===null?'—':($metrics['percent']>0?'+':'').number_format($metrics['percent'],1,',','.').'%' }}</td>
<td data-label="Stare" class="budget-state-cell">
    <div class="budget-progress-label state-{{ $state }}"><x-icon :name="in_array($state,['overrun','warning','shortfall'])?'alert-triangle':($state==='no_budget'?'minus-circle':'check-circle')"/><span>{{ $labels[$state] }}</span><span class="budget-utilization">{{ $usage===null?'—':number_format($usage,1,',','.').'%' }}</span></div>
    <div class="budget-progress" role="progressbar" aria-label="Procent din buget" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($progress) }}" aria-valuetext="{{ $usage===null?'Procent nedefinit':number_format($usage,1,',','.').'%' }}"><span class="budget-progress-fill fill-{{ $state }}" style="width:{{ $progress }}%"></span></div>
    <small class="budget-remaining">Sold: {{ $money::format($metrics['remaining']) }}</small>
</td>
