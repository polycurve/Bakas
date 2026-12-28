@php($codes = array_values($codes ?? []))
<div class="recovery-codes" data-recovery-codes>
    <ul class="codes" data-recovery-codes-list>
        @foreach ($codes as $code)
            <li><code>{{ $code }}</code></li>
        @endforeach
    </ul>
    <div class="recovery-code-actions no-print">
        <button type="button" class="btn-secondary" data-copy-codes><x-icon name="copy" :size="16" />Copy codes</button>
        <button type="button" class="btn-secondary" data-download-codes data-filename="bakas-recovery-codes.txt"><x-icon name="download" :size="16" />Download .txt</button>
        <button type="button" class="btn-secondary" data-print-codes><x-icon name="file-text" :size="16" />Print codes</button>
        <span role="status" class="recovery-copy-status" data-copy-status hidden></span>
    </div>
</div>
