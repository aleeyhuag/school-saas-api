{{-- The student's photo (4:5 portrait), top-right of the header. Needs $studentPhoto (data URI) and $density. --}}
@php
    $photoW = ['normal' => 56, 'compact' => 50, 'tight' => 42][$density ?? 'normal'] ?? 56;
    $photoH = (int) round($photoW * 1.25);
@endphp
<img src="{{ $studentPhoto }}" width="{{ $photoW }}" height="{{ $photoH }}" style="width: {{ $photoW }}px; height: {{ $photoH }}px; border: 1px solid #bbb;">
