<?php
declare(strict_types=1);

namespace Merlitti\Ugo\NLP;

interface LinguisticAnalyzerInterface
{
    public function analyze(string $text): AnalysisResult;
}