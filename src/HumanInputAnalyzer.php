<?php
namespace Merlitti\Ugo;

/**
 * Description of HumanInputAnalyzer
 *
 * @author David Merlitti
 */
class HumanInputAnalyzer {
  const QUESTION_MARK = '?';
  const EXLAMATION_MARK = '!';
  
  const LEMMA_PUNCT = '[PUNCT]';
  const LEMMA_SMILE = '[SMILE';
  
  const EMO_STATE_NEUTRAL = 'neutral';
  const EMO_STATE_HAPPY = 'happy';
  const EMO_STATE_UNHAPPY = 'unhappy';
  const EMO_STATE_SAD = 'sad';
  
  // http://www.italianlp.it/docs/ISST-TANL-POStagset.pdf
  const POS_TAG_A = 'A';   // adjective
  const POS_TAG_AP = 'AP'; // possessive adjective
  const POS_TAG_B = 'B';   // adverb
  const POS_TAG_BN = 'BN'; // negation adverb
  const POS_TAG_CC = 'CC'; // coordinative conjunction
  const POS_TAG_CS = 'CS'; // subordinative conjunction
  const POS_TAG_DE = 'DE'; // exclamative
  const POS_TAG_DI = 'DI'; // indefinite
  const POS_TAG_DQ = 'DQ'; // interrogative
  const POS_TAG_DR = 'DR'; // relative
  const POS_TAG_DD = 'DD'; // demonstrative
  const POS_TAG_E =  'E';  // preposition
  const POS_TAG_EA = 'EA'; // articulated preposition
  const POS_TAG_FB = 'FB'; // "balanced" punctuation (it: "inciso")
  const POS_TAG_FC = 'FC'; // clause boundary punctuation
  const POS_TAG_FF = 'FF'; // comma, hyphen
  const POS_TAG_FS = 'FS'; // sentence boundary punctuation
  const POS_TAG_I = 'I';   // interjection
  const POS_TAG_N = 'N';   // cardinal number
  const POS_TAG_NO = 'NO'; // ordinal number
  const POS_TAG_P = 'P';   // pronoun
  const POS_TAG_PD = 'PD'; // demonstrative pronoun
  const POS_TAG_PE = 'PE'; // personal pronoun
  const POS_TAG_PI = 'PI'; // indefinite pronoun
  const POS_TAG_PP = 'PP'; // possessive pronoun
  const POS_TAG_PQ = 'PQ'; // interrogative pronoun
  const POS_TAG_PR = 'PR'; // relative pronoun
  const POS_TAG_PC = 'PC'; // clitic pronoun
  const POS_TAG_RD = 'RD'; // determinative article
  const POS_TAG_RI = 'RI'; // indeterminative article
  const POS_TAG_S = 'S';   // common noun
  const POS_TAG_SA = 'SA'; // abbreviation
  const POS_TAG_SP = 'SP'; // proper noun
  const POS_TAG_T = 'T';   // predeterminer (tutto, entrambe, ambedue)
  const POS_TAG_V = 'V';   // main verb
  const POS_TAG_VA = 'VA'; // auxiliary verb
  const POS_TAG_VM = 'VM'; // modal verb
  const POS_TAG_X = 'X';   // residual class
  
  const NER_TAG_LOC = 'LOC'; // location
  const NER_TAG_ORG = 'ORG'; // organization
  const NER_TAG_PER = 'PER'; // person
  const NER_TAG_O = 'O';     // non-entity
    
  const CLITICS = [
    'mi' => 'io',   // Come mi chiamo? Come mi chiamo (io)? 
    'ti' => 'tu',   // Come ti chiami? => Come ti chiami (tu)?
    'si' => 'noi',  // Cosa si dice? => 
    'ci' => 'voi',  // Cosa ci dite? Cosa ci dite (voi)?
    'vi' => 'voi'   // Cosa vi mangiate? Cosa vi mangiate (voi)? 
  ];
  
  private $_input;
  private $_isAnswer;
  private $_isCommand;
  private $_isStatement;
  private $_isGreetings;
  private $_isInterjection;
  
  private $_greetings;
  
  private $_me;
  private $_you;  
  private $_facts;
  
  private $_words;
  
  private $_commands;
  
  private $_emoState;
  
  private $_analysedInput;
  
  private $_assetsDir = 'assets';
  
  private $_try = 0;
  
  public function __construct()
  {
    $this->loadAssets();
  }
  
  public function getWords()
  {
    return $this->_words;
  }
  
  public function wordsMatchPattern($pattern)
  {
    if (count($this->_words) == count($pattern)) {
      for($i = 0; $i < count($this->_words); $i++) {
        if ($this->_words[$i]['pos'] != $pattern[$i]) {
          return false;
        }
      }
      return true;
    }
    return false;
  }
  
  private function callTintAnalyzer2()
  {
    $uetext = urlencode($this->_input);
    $this->_try = 0;
    do {
      $url = "http://localhost:8012/tint?text=$uetext";
      $f = fopen($url, 'r');
      if ($f) {
        $json = fread($f, 200000);
        $this->_analysedInput = json_decode($json);
        if ($this->_analysedInput) {
          if (count($this->_analysedInput->sentences) > 0) {
            foreach ($this->_analysedInput->sentences[0]->tokens as $token) {
              $word = [
                  'text' => $token->word,
                  'lemma' => $token->lemma,
                  'pos' => $token->pos,
                  'ner' => $token->ner
              ];
              $this->_words[] = $word;
            }
          }
        }
        break;
      } else {
        $this->_try++;        
        $classpath = realpath(__DIR__ . '/../tint/lib') . '/*';
        $command = "java -cp \"$classpath\" eu.fbk.dh.tint.runner.TintServer";
        if ($this->_try > 3) {
          throw new \Exception("Impossibile avviare $command");
        }
        pclose(popen("START /B $command", 'r'));
        sleep(5);
      }
    } while(1);
  }
  
  private function callTintAnalyzer()
  {
    $input = tempnam(sys_get_temp_dir(), 'ugo_in_');
    file_put_contents($input, $this->_input);
    $output = tempnam(sys_get_temp_dir(), 'ugo_out_');
    $classpath = 'C:/Users/david/Documents/NetBeansProjects/Ugo/tint/lib/*';
    $command = "java -cp \"$classpath\" eu.fbk.dh.tint.runner.TintRunner -i \"$input\" -o \"$output\"";
    //$command = "\"C:\\Program Files\\Java\\jre1.8.0_221\\bin\\java.exe\" -version";
    exec($command, $out, $ret);
    if (file_exists($output)) {
      $json = file_get_contents($output);
      $this->_analysedInput = json_decode($json);
      if ($this->_analysedInput) {
        if (count($this->_analysedInput->sentences) > 0) {
          foreach ($this->_analysedInput->sentences[0]->tokens as $token) {
            $word = [
                'lemma' => $token->lemma,
                'pos' => $token->pos,
                'ner' => $token->ner
            ];
            $this->_words[] = $word;
          }
        }
      }
    }
  }
  
  private function doLinguisticAnalysis()
  {
    $this->_input = trim($this->_input);
    
    $this->_isAnswer = false;
    $this->_isCommand = false;
    $this->_isStatement = false;
    $this->_isInterjection = false;
    $this->_isGreetings = false;
    $this->_words = [];
    $this->_analysedInput = null;
            
    //$this->callTintAnalyzer();
    $this->callTintAnalyzer2();
    
    if (count($this->_words) > 0) {
      if ($this->endsWidth(HumanInputAnalyzer::LEMMA_PUNCT, HumanInputAnalyzer::QUESTION_MARK)) {
        $this->_isAnswer = true;
      } else {

        if ($this->endsWidth(HumanInputAnalyzer::LEMMA_PUNCT, HumanInputAnalyzer::EXLAMATION_MARK)) {
          $this->_isEnterjection = true;        
        }

        if (in_array($this->_words[0]['text'], $this->_greetings)) {
          $this->_isGreetings = true;
        } else {        
          // a questo punto si tratta di capire se si tratta di un comando:
          // calcola, ricordami, accendi, spegni, apri, chiudi, ferma, stop
          // oppure di una dichiarazione:
          // sono Davide, fa freddo, qui con me c'è Luigi, la vita è bella
          $word = $this->_words[0];
          if (in_array($word['lemma'], $this->_commands)) {
            $this->_isCommand = true;
          } else {
            $this->_isStatement = true;
          }
        }
      }
    }
  }
  
  private function doSentimentAnalysis()
  {
    // Lo stato emotivo dipende da vari fattori
    // Punto esclamativo, faccine, tono, gentilezza, livello di empatia
    $this->_emoState = HumanInputAnalyzer::EMO_STATE_NEUTRAL;
  }
  
  private function understand()
  {
    // la funzione understand() cerca di "capire"
    // A) capire per saper rispondere (answers). Esempi: 
    // * che ora è?
    // * quanto fa due più due?
    // * chi sei?
    // * chi è Mattarella?
    // * Davide è mortale?
    // * con chi hai parlato prima?
    // B) capire per imparare (facts). Esempi: 
    // * io sono Davide
    // * tu sei Ugo
    // * oggi è martedì (può controllare che in effetti oggi sia martedì)
    // * oggi è lunedì? (controlla e risponde Sì o No)
    // * sono triste
    // * sono felice
    // * tutti gli uomini sono mortali
    // * Davide è un uomo
    // C) capire per agire (actions). Esempi:
    // * accendi la luce
    // * leggi le news
    // * ricordami che domani devo andare dal dentista
    // * dimentica tutto
    // * dimentica tutto quello che ti ho detto ieri
    // * leggimi una poesia di Foscolo
    // 
    // In caso di ambiguità della domanda, deve essere capace di
    // fare domande per risolvere l'ambiguità. Esempi:
    // Sono io => Chi sei?
    // Leggimi una poesia di Ugo => Ugo chi? Ugo Foscolo o Ugo Betti?
    //$this->learn();
  }
  
  private function learn()
  {
    // La funzione di learn() è in grado di acquisire conoscenza intensionale
    // ed estensionale espressa dall'interlocutore durante il dialogo
    // Quando l'interlocutore usa il pronome "io" si riferisce a sé stesso;
    // quando usa il pronome "tu" si riferisce ad Ugo. Vanno gestiti anche altri
    // pronomi? Lui, noi, voi, essi? Potrebbe avere senso se nel discorso si
    // introducono terze persone (es. "Accanto a me c'è Antonio", "Lì c'è Marco", sta arrivando Maria ecc.)
    // aggiunge triple alla KB e regole di inferenza all'ontologia
    // può scoprire eventuali incoerenze, inconsistenze, incompletezze.
    // Esempi:
    // "io sono Davide" => PE V(essere) SP => (is, other, "Davide"), (is, other, person)
    // "io sono un uomo" => PE V(essere) RI S => (is, other, "uomo")
    // "tutti gli uomini sono mortali" => T RD S V A => (is, X, "uomo") -> (is, X, "mortale")
    // "tu sei molto intelligente" => PE V B A
    // "tu sei Ugo" => PE V SP
    //
    // Una entità (cosa, persona, animale, luogo) può avere zero o più nomi e zero o più attributi
    // io sono Davide
    //  io, essere, persona
    //  io, nome, Davide
    // io sono alto
    //  io, attributo, alto
    // io sono bello
    //  io, attributo, bello
    // io sono nato a Teramo
    //  io, luogo_nascita, Teramo
    // io sono nato il 9 giugno 1969
    //  io, data_nascita, 1969-06-09
    // io vivo nel Comune di Vecchiano
    // io vivo in Italia
    // io vivo a Nodica
    // mi piace ascoltare musica classica e jazz
    // ascolto anche musica pop
    // il tuo nome è Ugo
    //  io, nome, Ugo
    // il mio nome è Davide
    //  tu, nome, Davide
    
    // Implicazioni:
    // x, essere, Nome proprio => x, nome, Nome proprio
    // x, nome, Nome proprio => x, essere, Nome proprio
    // x, essere, aggettivo => x, attributo, aggettivo
    
    // compositivo o sostitutivo (il sesso è sostitutivo)
    
    // controllo di coerenza: se X è bello => x non brutto
    // quindi asserire che (x, essere, bello) implica che va eliminato (x, essere, brutto)
    // e anche fatti collegati (x, essere, orribile|ripugnante|schifoso|disgustoso)
    // elenco dei contrari:
    // buono: cattivo
    // bello: brutto
    // alto: basso
    // felice: infelice, triste
    // sinonimi e collegati
    // brutto: orribile, ripugnante, schifoso, disgustoso
    // cattivo: crudele
    // Gli alterati vengono ricondotti ai lemmi di base (cattivissimo => cattivo)
    
  }
  
  private function reply()
  {
    $sentence = [];
    
    if ($this->_isGreetings) {
      $sentence[] = 'Ciao';
      $sentence[] = '.';
    }
    
    foreach($sentence as $w) {
      echo $w;
    }
    echo "\n";
  }
  
  public function process($input) : void
  {            
    $this->_input = $input;
    
    $this->doLinguisticAnalysis();
    
    $this->doSentimentAnalysis();    
  }
  
  private function predicate(string $word) : void
  {
    // si aspetta un verbo
    // a seconda della persona e del modo può memorizzare un fatto ma deve
    // capire CHI compie l'azione (soggetto) e su chi ricade (complemento oggetto)
    // piove, nevica, muori, pensa, pentiti, partono
    if (array_key_exists($word, $this->_words)) {
      $lemmas = $this->_words[$word];
      foreach ($lemmas as $lemma) {
        if ($lemma['type'] == 'v') {
          $verb = $lemma['verb'];
          $pers = $lemma['pers'];
          $sp = $lemma['sp'];
        }
      }
    }
  }
  
  private function negPredicate(string $word) : void
  {
    // TODO
  }
  
  private function insult(string $word) : void
  {
    // si aspetta un insulto: cretino, stronzo, stupido, scemo, fesso
    $insults = [
      'scemo',
      'cretino',
      'stronzo',
      'stupido',
      'fesso',
      'idiota',
      'imbecille'
    ];
    
    if (in_array($word, $insults)) {
      $this->_emoState = HumanInputAnalyzer::EMO_STATE_UNHAPPY;
    }
  }
  
  private function compliment(string $word) : void
  {
    // si aspetta un complimento: bravo, bravissimo, buono, ottimo, geniale, genio
  }
  
  private function verbSubject(string $verb, string $subject) : void
  {
    // [tu] sei Ugo, [tu] sei cretino, [lui] fa caldo, [tu] sei cretino, [io] sono Davide
    
    // deve capire verbo, soggetto e oggetto
  }
  
  private function negVerbSubject(string $verb, string $subject) : void
  {
    // TODO
  }
    
  private function subjectVerb(string $subject, string $verb) : void
  {
    // dio esiste, Mario piange, lei cade, tutti muoiono, qualcuno soffre
    // tutti=quantificatore universale
    // qualcuno=quantificatore esistenziale
  }
  
  private function subjectVerbObject(string $subject, string $verb, $object) : void
  {
    // Mario uccide Carlo
    // io sono Davide
    // tu sei Ugo
    // io sono te
    // tu sei me
    // tu sei scemo
    
    // il soggetto e l'oggetto possono essere nomi o un pronomi
    
  }
  
  private function articleObjectVerb(string $article, string $subject, string $verb) : void
  {
    // La casa crolla, un uomo muore, la farfalla vola
  }
          
  private function parseInput() : array
  {
    $text = $this->_input;
    //$words = explode(' ', $text);
    $words = preg_split("/[\s,]+/", $text);
    
    return $words;
  }
  
  private function parseStatement() : void
  {
    // si aspetta di riconoscere dei modelli linguistici noti
    // e di memorizzare nuovi fatti o di eliminare fatti memorizzati
    
    $words = $this->parseInput();
    
    switch(count($words)) {
      case 1:
        verb($words[0]);
        insult($words[0]);
        compliment($words[0]);
        break;
      
      case 2:
        if ($words[0] == 'non') {
          negVerb($words[1]);
        } else {
          verbSubject($words[0], $words[1]);
          objectVerb($words[0], $words[1]);
        }
        break;
      
      case 3:
        if ($words[0] == 'non') {
          negVerbSubject($words[1], $words[2]);
        } else {
          articleObjectVerb($words[0], $words[1], $words[2]);
          subjectVerbObject($words[0], $words[1], $words[3]);
        }
        break;
      
      case 4:
        break;
    }

    // sono, sei, è
    
    // [articolo] X essere Y
    // X == 'tu' X == 'io'
  }
  
  private function parseAnswer() : void
  {
    
  }
  
  public function isAnswer() : bool
  {
    return $this->_isAnswer;
  }
  
  public function isStatement() : bool
  {
    return $this->_isStatement;
  }

  public function isCommand() : bool
  {
    return $this->_isCommand;
  }
  
  public function isGreetings() : bool
  {
    return $this->_isGreetings;
  }
  
  private function endsWidth($lemma, $text) : bool
  {
    //return substr_compare($str, $test, strlen($str)-strlen($test), strlen($test)) === 0;
    if ($this->_words && count($this->_words)) {
      $word = $this->_words[count($this->_words) - 1];
      if ($word['lemma'] == $lemma && $word['text'] == $text) {
        return true;
      }
    }
    return false;
  }
  
  private function loadAssets() : void
  {
    $this->loadGreetings();
    //$this->loadLemmary();
    $this->loadCommands();
  }
  
  private function readAssetsFile($filename)
  {
    $dir = dirname(__FILE__) . '/../' . $this->_assetsDir;
    if (is_file("$dir/$filename")) {
      $lines = file("$dir/$filename");
      foreach ($lines as &$line) {
        $line = trim($line);
      }
      return $lines;
    }
    return false;
  }
  
  private function loadGreetings() : void
  {
    $this->_greetings = $this->readAssetsFile('greetings.txt');
  }
  
  private function loadCommands() : void
  {
    $this->_commands = $this->readAssetsFile('commands.txt');    
  }
  
  private function loadLemmary() : void
  {
    $dir = dirname(__FILE__) . DIRECTORY_SEPARATOR . $this->_assetsDir . DIRECTORY_SEPARATOR;
    $this->_words = [];
    if (is_file("{$dir}lemmary.txt")) {
      $file = fopen("{$dir}lemmary.txt", 'r');
      if ($file) {
        $row = 0;
        while($line = fgets($file)) {
          $row++;
          $line = trim($line);
          if ($line && $line[0] != '#') {
            $parts = explode(' ', $line);
            if (count($parts) > 2) {
              $word = $parts[0];
              $type = $parts[1];
              $lemma = ['type' => $type];
              switch($type) {
                case 'v': // verbo
                  $lemma['verb'] = $parts[2];
                  $lemma['pers'] = $parts[3];
                  $lemma['sp'] = $parts[4];
                  break;
                
                case 'a': // articolo
                  $lemma['sub'] = $parts[2];
                  $lemma['gen'] = $parts[3];
                  break;
                
                case 's': // sostantivo
                  $lemma['gen'] = $parts[2];
                  break;                                
              }
              if (array_key_exists($word, $this->_words)) {
                $this->_words[] = [$lemma];
              } else {
                $this->_words[$word] = [$lemma];
              }
            } else {
              throw new RuntimeException('Lemma non valido a riga ' . $row);
            }
          }
        }
        fclose($file);
      }
    } else {
      throw new RuntimeException('Impossibile caricare il lemmario');
    }
  }
}
