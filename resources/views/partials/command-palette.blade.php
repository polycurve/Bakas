<div class="palette-backdrop" data-command-palette-backdrop hidden></div>
<div class="command-palette" id="command-palette" role="dialog" aria-modal="true" aria-labelledby="command-palette-title" data-command-palette hidden>
    <div class="palette-panel">
        <div class="palette-head">
            <x-icon name="command" :size="20" />
            <label class="sr-only" id="command-palette-title" for="command-palette-input">Jump to page launcher</label>
            <input id="command-palette-input" type="search" data-command-palette-input placeholder="Jump to a page or screen…" autocomplete="off">
            <button type="button" class="palette-close" data-command-palette-close aria-label="Close Jump to palette"><x-icon name="x" :size="20" /></button>
        </div>
        <ul class="palette-list" data-command-palette-list>
            @foreach ($paletteCommands as $command)
                <li>
                    <a href="{{ route($command['route']) }}" class="palette-item" data-command-item data-command-keywords="{{ strtolower($command['label'].' '.$command['group'].' '.$command['keywords']) }}">
                        <x-icon :name="$command['icon']" :size="16" />
                        <span class="palette-item-label">{{ $command['label'] }}</span>
                        <span class="palette-item-group">{{ $command['group'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <p class="palette-empty note" data-command-palette-empty hidden>No matching pages.</p>
        <div class="palette-shortcuts" data-palette-shortcuts aria-label="Keyboard shortcuts">
            <span class="palette-shortcut"><kbd>Ctrl K</kbd> Open or close Jump to</span>
            <span class="palette-shortcut"><kbd>↑</kbd> <kbd>↓</kbd> Move between pages</span>
            <span class="palette-shortcut"><kbd>Enter</kbd> Open selected page</span>
            <span class="palette-shortcut"><kbd>Esc</kbd> Close palette</span>
        </div>
        <p class="palette-foot note">This palette jumps to pages your role can access. Use the top search bar to find sections, subjects, and students in your scope.</p>
    </div>
</div>
