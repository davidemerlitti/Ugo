<?php
namespace Merlitti\Ugo;

/**
 * Description of KnowledgeBase
 *
 * @author Davide Merlitti
 */
class KnowledgeBase {
  
  private $_facts = [];
  private $_rules = [];
  
  public function __construct()
  {    
  }
  
  /**
   * Aggiunge un nuovo fatto alla Knowledge Base con dimensione temporale.
   *
   * @param string $s Il soggetto del fatto.
   * @param string $p Il predicato (verbo) del fatto.
   * @param string $o L'oggetto del fatto.
   * @param string|null $tense Il tempo del verbo (es. 'presente', 'imperfetto').
   * @param int|null $validity_start Timestamp di inizio validità del fatto.
   * @param int|null $validity_end Timestamp di fine validità del fatto.
   */
  public function addFact($s, $p, $o, $tense = null, $validity_start = null, $validity_end = null) : void 
  {
    // Per ora, consideriamo un fatto duplicato se S, P, O sono identici.
    // In futuro potremmo voler aggiornare un fatto esistente invece di ignorarlo.
    if (!$this->findBySubjectPredicateAndObject($s, $p, $o)) {
      
      $newFact = [
        'subject' => $s,
        'predicate' => $p,
        'object' => $o,
        'tense' => $tense,
        'timestamp' => time(), // Aggiungiamo sempre il timestamp di quando abbiamo imparato il fatto
        'validity_start' => $validity_start,
        'validity_end' => $validity_end
      ];

      $this->_facts[] = $newFact;
      $this->applyInference($s, $p, $o); // L'inferenza per ora aggiunge fatti "senza tempo"
    }
  }
  
  private function isName($name) {
    $names = ['Davide', 'Pietro', 'Marco', 'Chiara', 'Ugo']; // Aggiunto Ugo
    return in_array($name, $names);
  }
  
  private function applyInference($s, $p, $o) : void
  {
    if ($p == 'essere' && $this->isName($o)) {
      // Quando deriviamo un fatto, lo aggiungiamo come "atemporale" (tense, validity sono null)
      $this->addFact($s, 'chiamare', $o);
    }
  }
  
  public function removeFact($s, $p, $o) : void 
  {
    foreach($this->_facts as $key => $fact) {
      if ($s == $fact['subject'] && $p == $fact['predicate'] && $o == $fact['object']) {
        unset($this->_facts[$key]);
        // Re-indicizziamo l'array per evitare "buchi"
        $this->_facts = array_values($this->_facts);
        break;
      }
    }
  }
  
  public function removeAllFacts() : void
  {
    $this->_facts = [];
  }
  
  public function addRule() : void
  {
    // Logica per le regole non ancora implementata
  }
  
  /**
   * Trova il primo fatto che corrisponde esattamente a S, P, O.
   * Utile per verificare la duplicazione.
   */
  public function findBySubjectPredicateAndObject($s, $p, $o)
  {
    foreach($this->_facts as $fact) {
      if ($s == $fact['subject'] && $p == $fact['predicate'] && $o == $fact['object']) {
        return $fact; // Ritorna l'intero array del fatto
      }
    }
    return false;
  }
  
  /**
   * Trova tutti i fatti che corrispondono a un dato Soggetto e Predicato.
   */
  public function findAllBySubjectAndPredicate($s, $p)
  {
    $found = [];
    foreach($this->_facts as $fact) {
      if ($s == $fact['subject'] && $p == $fact['predicate']) {
        $found[] = $fact;
      }
    }
    return $found;
  }
  
  /**
   * Trova tutti i fatti che corrispondono a un dato Predicato e Oggetto.
   */
  public function findAllByPredicateAndObject($p, $o)
  {
    $found = [];
    foreach($this->_facts as $fact) {
      if ($p == $fact['predicate'] && $o == $fact['object']) {
        $found[] = $fact;
      }
    }
    return $found;
  }
  
  public function dump()
  {
    // TODO
  }
}


