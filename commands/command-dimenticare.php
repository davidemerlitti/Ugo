<?php

$patternV_CS_PE_V_SP = [
  HumanInputAnalyzer::POS_TAG_V,
  HumanInputAnalyzer::POS_TAG_CS,
  HumanInputAnalyzer::POS_TAG_PE,
  HumanInputAnalyzer::POS_TAG_V,
  HumanInputAnalyzer::POS_TAG_SP,
];

$patternV_PI = [
  HumanInputAnalyzer::POS_TAG_V,
  HumanInputAnalyzer::POS_TAG_PI,
];

if ($analyzer->wordsMatchPattern($patternV_CS_PE_V_SP)) {
  $words = $analyzer->getWords();
  $pe = $words[2]['lemma'];
  $v = $words[3]['lemma'];
  $sp = $words[4]['lemma'];    
  $kb->removeFact($pe, $v, $sp);
  fprintf($file, "Ho dimenticato\n");
} else if ($analyzer->wordsMatchPattern($patternV_PI)) {
  $words = $analyzer->getWords();
  $pi = $words[1]['lemma'];
  if ($pi == 'tutto') {
    $kb->removeAllFacts();
    fprintf($file, "Ho dimenticato tutto\n");
  }
}

