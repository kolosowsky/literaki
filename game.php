<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

$dictionary = [];
$dictFile = __DIR__ . '/words.json';
if (file_exists($dictFile)) {
    $json = file_get_contents($dictFile);
    $data = json_decode($json, true);
    if (is_array($data)) {
        $dictionary = $data;
    }
}
if (empty($dictionary)) {
    $dictionary = [
        ['word' => 'KOT', 'hint' => 'Małe domowe zwierzę.'],
        ['word' => 'DOM', 'hint' => 'Miejsce zamieszkania.'],
    ];
}

function normalize($str) {
    $str = mb_strtoupper($str, 'UTF-8');
    return trim($str);
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'new') {
    $entry = $dictionary[array_rand($dictionary)];
    $word = isset($entry['word']) ? $entry['word'] : '';
    $hint = isset($entry['hint']) ? $entry['hint'] : '';

    $_SESSION['secret'] = normalize($word);
    $_SESSION['hint'] = $hint;
    $_SESSION['guesses'] = [];
    $_SESSION['maxTries'] = 6;
    $_SESSION['revealedPositions'] = [];

    echo json_encode([
        'status' => 'ok',
        'wordLength' => mb_strlen($_SESSION['secret'], 'UTF-8'),
        'maxTries' => $_SESSION['maxTries'],
        'hasHint' => $hint !== '',
    ]);
    exit;
}

if ($action === 'hint') {
    if (!isset($_SESSION['secret'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Gra nie została zainicjowana.']);
        exit;
    }
    $hint = $_SESSION['hint'] ?? '';
    if ($hint === '') {
        echo json_encode(['status' => 'error', 'message' => 'Brak podpowiedzi dla tego słowa.']);
        exit;
    }
    echo json_encode([
        'status' => 'ok',
        'hint' => $hint,
    ]);
    exit;
}

if ($action === 'reveal') {
    if (!isset($_SESSION['secret'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Gra nie została zainicjowana.']);
        exit;
    }

    $secret = $_SESSION['secret'];
    $length = mb_strlen($secret, 'UTF-8');
    $revealed = $_SESSION['revealedPositions'] ?? [];

    $available = [];
    for ($i = 0; $i < $length; $i++) {
        if (!in_array($i, $revealed, true)) {
            $available[] = $i;
        }
    }

    if (empty($available)) {
        echo json_encode(['status' => 'error', 'message' => 'Brak dodatkowych liter do ujawnienia.']);
        exit;
    }

    $index = $available[array_rand($available)];
    $letter = mb_substr($secret, $index, 1, 'UTF-8');
    $revealed[] = $index;
    $_SESSION['revealedPositions'] = $revealed;

    echo json_encode([
        'status' => 'ok',
        'position' => $index + 1,
        'letter' => $letter,
    ]);
    exit;
}

if ($action === 'guess') {
    if (!isset($_SESSION['secret'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Gra nie została zainicjowana.']);
        exit;
    }

    $secret = $_SESSION['secret'];
    $maxTries = $_SESSION['maxTries'] ?? 6;
    $guesses = $_SESSION['guesses'] ?? [];

    if (count($guesses) >= $maxTries) {
        echo json_encode(['status' => 'finished', 'message' => 'Brak prób.', 'secret' => $secret]);
        exit;
    }

    $input = $_POST['guess'] ?? '';
    $guess = normalize($input);

    if ($guess === '' || mb_strlen($guess, 'UTF-8') !== mb_strlen($secret, 'UTF-8')) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'Słowo musi mieć ' . mb_strlen($secret, 'UTF-8') . ' liter(y).',
        ]);
        exit;
    }

    $length = mb_strlen($secret, 'UTF-8');

    $secretLetters = [];
    $guessLetters = [];
    for ($i = 0; $i < $length; $i++) {
        $secretLetters[$i] = mb_substr($secret, $i, 1, 'UTF-8');
        $guessLetters[$i] = mb_substr($guess, $i, 1, 'UTF-8');
    }

    $result = [];
    $secretUsage = array_fill(0, $length, false);

    for ($i = 0; $i < $length; $i++) {
        if ($guessLetters[$i] === $secretLetters[$i]) {
            $result[$i] = 'correct';
            $secretUsage[$i] = true;
        }
    }

    for ($i = 0; $i < $length; $i++) {
        if (isset($result[$i])) {
            continue;
        }
        $state = 'absent';
        for ($j = 0; $j < $length; $j++) {
            if (!$secretUsage[$j] && $guessLetters[$i] === $secretLetters[$j]) {
                $state = 'present';
                $secretUsage[$j] = true;
                break;
            }
        }
        $result[$i] = $state;
    }

    $guesses[] = [
        'guess' => $guessLetters,
        'result' => $result,
    ];
    $_SESSION['guesses'] = $guesses;

    $won = $guess === $secret;
    $remaining = $maxTries - count($guesses);

    $keyboardStates = [];
    foreach ($guesses as $g) {
        foreach ($g['guess'] as $idx => $letter) {
            $state = $g['result'][$idx];
            if (!isset($keyboardStates[$letter])) {
                $keyboardStates[$letter] = $state;
            } else {
                $priority = ['absent' => 0, 'present' => 1, 'correct' => 2];
                if ($priority[$state] > $priority[$keyboardStates[$letter]]) {
                    $keyboardStates[$letter] = $state;
                }
            }
        }
    }

    echo json_encode([
        'status' => $won ? 'won' : ($remaining <= 0 ? 'lost' : 'ok'),
        'guess' => $guessLetters,
        'result' => $result,
        'guesses' => $guesses,
        'remaining' => $remaining,
        'secret' => $won || $remaining <= 0 ? $secret : null,
        'keyboard' => $keyboardStates,
        'showHint' => !$won && $remaining === 1,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['status' => 'error', 'message' => 'Nieznana akcja.']);
