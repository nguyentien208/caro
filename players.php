<?php
// Disable error display to prevent HTML in JSON response
error_reporting(0);
ini_set('display_errors', 0);
ini_set('max_execution_time', 30);
ini_set('memory_limit', '128M');

function logRequest($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] PLAYERS API: $message\n";
    file_put_contents('api.log', $logEntry, FILE_APPEND | LOCK_EX);
}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $inputRaw = file_get_contents('php://input');
    if (empty($inputRaw)) {
        echo json_encode(['success' => false, 'error' => 'No input data']);
        exit;
    }
    
    $input = json_decode($inputRaw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
        exit;
    }
    
    $action = $input['action'] ?? '';
    if (empty($action)) {
        echo json_encode(['success' => false, 'error' => 'No action specified']);
        exit;
    }

// Player data storage
$playersDir = __DIR__ . '/players/';
if (!is_dir($playersDir)) {
    mkdir($playersDir, 0777, true);
}

$playersFile = $playersDir . 'players.json';
$leaderboardFile = $playersDir . 'leaderboard.json';

function loadPlayers() {
    global $playersFile;
    if (file_exists($playersFile)) {
        return json_decode(file_get_contents($playersFile), true) ?: [];
    }
    return [];
}

function savePlayers($players) {
    global $playersFile;
    file_put_contents($playersFile, json_encode($players, JSON_PRETTY_PRINT));
}

function getOrCreatePlayer($playerName) {
    $players = loadPlayers();
    $playerId = md5(strtolower(trim($playerName)));
    
    if (!isset($players[$playerId])) {
        $players[$playerId] = [
            'id' => $playerId,
            'name' => trim($playerName),
            'rating' => 1000,
            'games_played' => 0,
            'wins' => 0,
            'losses' => 0,
            'draws' => 0,
            'created_at' => time(),
            'last_played' => time()
        ];
        savePlayers($players);
    } else {
        // Update last played time
        $players[$playerId]['last_played'] = time();
        savePlayers($players);
    }
    
    return $players[$playerId];
}

function calculateEloChange($playerRating, $opponentRating, $result) {
    // K-factor (higher for newer players)
    $K = 32;
    
    // Expected score
    $expectedScore = 1 / (1 + pow(10, ($opponentRating - $playerRating) / 400));
    
    // Actual score (1 = win, 0.5 = draw, 0 = loss)
    $actualScore = $result;
    
    // Rating change
    $ratingChange = round($K * ($actualScore - $expectedScore));
    
    return $ratingChange;
}

function updatePlayerRatings($player1Name, $player2Name, $result) {
    $players = loadPlayers();
    
    $player1 = getOrCreatePlayer($player1Name);
    $player2 = getOrCreatePlayer($player2Name);
    
    $player1Id = $player1['id'];
    $player2Id = $player2['id'];
    
    // Calculate ELO changes
    if ($result === 'player1_win') {
        $player1Change = calculateEloChange($player1['rating'], $player2['rating'], 1);
        $player2Change = calculateEloChange($player2['rating'], $player1['rating'], 0);
        
        $players[$player1Id]['wins']++;
        $players[$player2Id]['losses']++;
    } elseif ($result === 'player2_win') {
        $player1Change = calculateEloChange($player1['rating'], $player2['rating'], 0);
        $player2Change = calculateEloChange($player2['rating'], $player1['rating'], 1);
        
        $players[$player1Id]['losses']++;
        $players[$player2Id]['wins']++;
    } else { // draw
        $player1Change = calculateEloChange($player1['rating'], $player2['rating'], 0.5);
        $player2Change = calculateEloChange($player2['rating'], $player1['rating'], 0.5);
        
        $players[$player1Id]['draws']++;
        $players[$player2Id]['draws']++;
    }
    
    // Apply rating changes
    $players[$player1Id]['rating'] += $player1Change;
    $players[$player2Id]['rating'] += $player2Change;
    
    // Update games played
    $players[$player1Id]['games_played']++;
    $players[$player2Id]['games_played']++;
    
    // Update last played
    $players[$player1Id]['last_played'] = time();
    $players[$player2Id]['last_played'] = time();
    
    savePlayers($players);
    updateLeaderboard();
    
    return [
        'player1' => [
            'name' => $player1Name,
            'old_rating' => $player1['rating'],
            'new_rating' => $players[$player1Id]['rating'],
            'change' => $player1Change
        ],
        'player2' => [
            'name' => $player2Name,
            'old_rating' => $player2['rating'],
            'new_rating' => $players[$player2Id]['rating'],
            'change' => $player2Change
        ]
    ];
}

function updateLeaderboard() {
    global $leaderboardFile;
    $players = loadPlayers();
    
    // Filter players with 1050+ rating and sort by rating
    $qualifiedPlayers = array_filter($players, function($player) {
        return $player['rating'] >= 1050;
    });
    
    // Sort by rating descending
    uasort($qualifiedPlayers, function($a, $b) {
        return $b['rating'] - $a['rating'];
    });
    
    // Take top 10
    $leaderboard = array_slice($qualifiedPlayers, 0, 10, true);
    
    file_put_contents($leaderboardFile, json_encode(array_values($leaderboard), JSON_PRETTY_PRINT));
}

function getLeaderboard() {
    global $leaderboardFile;
    if (file_exists($leaderboardFile)) {
        return json_decode(file_get_contents($leaderboardFile), true) ?: [];
    }
    return [];
}

switch ($action) {
    case 'get_or_create_player':
        $playerName = $input['player_name'] ?? '';
        if (!$playerName) {
            echo json_encode(['success' => false, 'error' => 'Player name required']);
            exit;
        }
        
        $player = getOrCreatePlayer($playerName);
        echo json_encode(['success' => true, 'player' => $player]);
        break;
        
    case 'update_ratings':
        $player1Name = $input['player1_name'] ?? '';
        $player2Name = $input['player2_name'] ?? '';
        $result = $input['result'] ?? '';
        
        if (!$player1Name || !$player2Name || !$result) {
            echo json_encode(['success' => false, 'error' => 'Missing parameters']);
            exit;
        }
        
        $ratingChanges = updatePlayerRatings($player1Name, $player2Name, $result);
        echo json_encode(['success' => true, 'rating_changes' => $ratingChanges]);
        break;
        
    case 'get_leaderboard':
        $leaderboard = getLeaderboard();
        echo json_encode(['success' => true, 'leaderboard' => $leaderboard]);
        break;
        
    case 'get_player_stats':
        $playerName = $input['player_name'] ?? '';
        if (!$playerName) {
            echo json_encode(['success' => false, 'error' => 'Player name required']);
            exit;
        }
        
        $player = getOrCreatePlayer($playerName);
        $leaderboard = getLeaderboard();
        
        // Find rank
        $rank = null;
        foreach ($leaderboard as $index => $leaderPlayer) {
            if ($leaderPlayer['id'] === $player['id']) {
                $rank = $index + 1;
                break;
            }
        }
        
        echo json_encode([
            'success' => true, 
            'player' => $player,
            'rank' => $rank,
            'qualified_for_ranking' => $player['rating'] >= 1050
        ]);
        break;
        
        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            break;
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
} catch (Error $e) {
    echo json_encode(['success' => false, 'error' => 'Fatal error occurred']);
}
?>