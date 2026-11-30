<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class VetmuLayout extends Component
{
    public function render(): View
    {
        return view('layouts.vetmu');
    }
}
