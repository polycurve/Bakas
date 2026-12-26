<?php

namespace App\View\Components;

use App\Support\Ui\StatusCatalog;
use Illuminate\View\Component;
use Illuminate\View\View;

class StatusBadge extends Component
{
    public function __construct(
        public string $kind,
        public ?string $value = null,
    ) {}

    public function render(): View
    {
        return view('components.status-badge', [
            'label' => StatusCatalog::label($this->kind, $this->value),
            'tone' => StatusCatalog::tone($this->kind, $this->value),
        ]);
    }
}
