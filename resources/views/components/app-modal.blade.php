@props(['id', 'title'])
<dialog class="app-modal" id="{{ $id }}" data-app-modal aria-labelledby="{{ $id }}-title">
    <div class="app-modal-panel">
        <div class="app-modal-head">
            <h2 id="{{ $id }}-title">{{ $title }}</h2>
            <button type="button" class="app-modal-close" data-modal-close aria-label="Close dialog"><x-icon name="x" :size="20" /></button>
        </div>
        <div class="app-modal-body">
            {{ $slot }}
        </div>
    </div>
</dialog>
