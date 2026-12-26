<?php

namespace App\View\Components;

use App\Support\Ui\IconCatalog;
use Illuminate\View\Component;
use Illuminate\View\View;
use InvalidArgumentException;

class Icon extends Component
{
    public int $size;

    public ?string $label;

    public function __construct(
        public string $name,
        int|string $size = 20,
        ?string $label = null,
    ) {
        if (! IconCatalog::has($name)) {
            throw new InvalidArgumentException("Unknown BAKAS icon [{$name}].");
        }

        $resolvedSize = (int) $size;
        $this->size = in_array($resolvedSize, IconCatalog::SIZES, true) ? $resolvedSize : 20;
        $this->label = $label !== null && trim($label) !== '' ? trim($label) : null;
    }

    public function render(): View
    {
        return view('components.icon', [
            'paths' => IconCatalog::path($this->name),
            'strokeWidth' => IconCatalog::STROKE_WIDTH,
        ]);
    }
}
