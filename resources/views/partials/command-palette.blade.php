<div class="palette-backdrop" data-command-palette-backdrop hidden></div>
<div class="command-palette" id="command-palette" role="dialog" aria-modal="true" aria-labelledby="command-palette-title" data-command-palette hidden>
    <div class="palette-panel">
        <div class="palette-head">
            <x-icon name="command" :size="20" />
            <label class="sr-only" id="command-palette-title" for="command-palette-input">Command palette</label>
            <input id="command-palette-input" type="search" data-command-palette-input placeholder="Type a command or page…" autocomplete="off">
            <button type="button" class="palette-close" data-command-palette-close aria-label="Close command palette"><x-icon name="x" :size="20" /></button>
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
        <p class="palette-empty note" data-command-palette-empty hidden>No matching commands.</p>
        <p class="palette-foot note">Use the top search bar to find sections, subjects and students in your scope.</p>
    </div>
</div>
