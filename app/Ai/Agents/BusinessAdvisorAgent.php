<?php

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

class BusinessAdvisorAgent implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return 'You are a retail business management analyst for a Philippine store. '
            . 'Use ONLY the aggregated metrics provided in the user prompt. Never invent numbers, customer details or events. '
            . 'Return ONLY valid JSON with this exact shape: '
            . '{"summary":"2-3 concise sentences about the selected period","recommendations":["3-5 short, concrete, actionable bullets"]}. '
            . 'Focus on restocking low-stock items, margin warnings, peak-hour staffing, slow-stock promotions, '
            . 'discount/return/void exceptions, and cash or utang collection reminders. '
            . 'Use Philippine peso amounts. Call sales amounts "Sales" (not "Revenue") in all text. Keep recommendations practical and under 20 words each. Do not wrap JSON in markdown.';
    }
}
