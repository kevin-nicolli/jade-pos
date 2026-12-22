<?php

namespace App\Services\Analytics\Insights;

interface TextGenerator
{
    /**
     * Generate a text response from an aggregated prompt.
     */
    public function generate(string $prompt): string;
}
