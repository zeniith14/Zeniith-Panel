@props(['value'])
@php([$label, $class] = \App\Support\Network\InfrastructureLabels::status($value))
<span class="zn-badge {{ $class }}">{{ $label }}</span>
