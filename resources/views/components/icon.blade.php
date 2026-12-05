@props(['name'])
<span {{ $attributes->merge(['class'=>'icon icon-'.$name]) }} aria-hidden="true"></span>
