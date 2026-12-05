@props(['name'])
@php
    // Lucide font classes use canonical names; support the older aliases used in templates.
    $name = match($name) {
        'check-circle'=>'circle-check',
        'minus-circle'=>'circle-minus',
        'x-circle'=>'circle-x',
        'alert-triangle'=>'triangle-alert',
        default=>$name,
    };
@endphp
<span {{ $attributes->merge(['class'=>'icon icon-'.$name]) }} aria-hidden="true"></span>
