{{-- The principal's signature image (the one uploaded for ID cards), scaled to fit a small box,
     or an empty space of the same height when none is uploaded — so there is always room to sign by hand.
     Needs $signature (['uri','width','height'] or null) and $density. --}}
@php
    $sigBoxH = ['normal' => 44, 'compact' => 36, 'tight' => 28][$density ?? 'normal'] ?? 44;
    $sigBoxW = 150;
    $sigW = $sigH = null;
    if (!empty($signature)) {
        $sigScale = min($sigBoxW / max(1, $signature['width']), $sigBoxH / max(1, $signature['height']));
        $sigW = max(1, (int) round($signature['width'] * $sigScale));
        $sigH = max(1, (int) round($signature['height'] * $sigScale));
    }
@endphp
@if($sigW)
    <img src="{{ $signature['uri'] }}" width="{{ $sigW }}" height="{{ $sigH }}" style="width: {{ $sigW }}px; height: {{ $sigH }}px;">
@else
    <div style="height: {{ $sigBoxH }}px;"></div>
@endif
