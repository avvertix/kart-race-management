<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\Championship;
use Illuminate\Support\Collection;
use Livewire\Component;

class CategorySelector extends Component
{
    public $name;

    public $value;

    /**
     * @var Collection
     */
    public $categories;

    /**
     * @var Championship
     */
    public $championship;

    public $search;

    public function __construct()
    {
        $search = null;
    }

    public function render()
    {
        $this->categories = $this->search
            ? $this->championship->categories()->enabled()->orderBy('name', 'asc')->search($this->search)->get()
            : $this->championship->categories()->orderBy('name', 'asc')->enabled()->get();

        return view('livewire.category-selector');
    }
}
