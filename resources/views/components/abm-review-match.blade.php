@props(['value', 'query' => ''])
@php
    $value = (string) $value;
    $query = trim($query);
    $parts = [];
    $offset = 0;
    if ($query !== '') {
        while (($position = mb_stripos($value, $query, $offset)) !== false) {
            $parts[] = [false, mb_substr($value, $offset, $position - $offset)];
            $parts[] = [true, mb_substr($value, $position, mb_strlen($query))];
            $offset = $position + mb_strlen($query);
        }
    }
    $parts[] = [false, mb_substr($value, $offset)];
@endphp
@foreach($parts as [$matched, $part])@if($matched)<mark>{{ $part }}</mark>@else{{ $part }}@endif@endforeach
