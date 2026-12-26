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
        $icons = [
            'success' => 'circle-check',
            'info' => 'info',
            'warning' => 'triangle-alert',
            'danger' => 'circle-x',
            'neutral' => 'circle',
        ];
        $tone = StatusCatalog::tone($this->kind, $this->value);

        return view('components.status-badge', [
            'label' => StatusCatalog::label($this->kind, $this->value),
            'tone' => $tone,
            'icon' => $icons[$tone] ?? 'circle',
        ]);
    }
}
