<?php

namespace App\Ai;

use App\Models\Generation;

interface GenerationProvider
{
    public function generate(Generation $generation): string;

    /**
     * @return list<string>
     */
    public function models(): array;
}
