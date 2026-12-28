@props(['label' => 'Actions'])
<details class="row-menu" data-row-menu>
    <summary class="row-menu-trigger"><x-icon name="more-horizontal" :size="16" /><span>{{ $label }}</span></summary>
    <div class="row-menu-list">
        {{ $slot }}
    </div>
</details>
