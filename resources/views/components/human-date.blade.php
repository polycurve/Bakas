@props(['value' => null, 'relative' => false, 'dateOnly' => false])
@php
    $raw = $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (is_string($value) ? $value : null);
    $hasValue = $raw !== null && trim($raw) !== '';
    $display = $hasValue
        ? ($dateOnly ? \App\Support\Ui\HumanDate::formatDateOnly($raw) : \App\Support\Ui\HumanDate::format($raw))
        : '—';
    $title = $hasValue ? \App\Support\Ui\HumanDate::title($raw) : '';
    $relativeText = ($hasValue && $relative) ? \App\Support\Ui\HumanDate::relative($raw) : null;
@endphp
@if (! $hasValue)
    <span class="date-empty">—</span>
@else
    <time class="human-date" datetime="{{ \App\Support\Ui\HumanDate::isoUtc($raw) }}" title="{{ $title }}">{{ $display }}</time>@if ($relativeText !== null)<span class="date-relative" title="{{ $title }}"> · {{ $relativeText }}</span>@endif
@endif
