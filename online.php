<?php
// Disable error display to prevent HTML in JSON response
error_reporting(0);
ini_set('display_errors', 0);
ini_set('max_execution_time', 30);
ini_set('memory_limit', '128M');

function logRequest($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] ONLINE API: $message\n";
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
    logRequest("Received request - Method: " . $_SERVER['REQUEST_METHOD']);
    
    $inputRaw = file_get_contents('php://input');
    if (empty($inputRaw)) {
        logRequest("Error: No input data");
        echo json_encode(['success' => false, 'error' => 'No input data']);
        exit;
    }
    
    $input = json_decode($inputRaw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        logRequest("Error: Invalid JSON - " . json_last_error_msg());
        echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
        exit;
    }
    
    $action = $input['action'] ?? '';
    logRequest("Action: " . $action);
    
    if (empty($action)) {
        logRequest("Error: No action specified");
        echo json_encode(['success' => false, 'error' => 'No action specified']);
        exit;
    }

    // Simple file-based storage (in production, use database)
    $gamesDir = __DIR__ . '/games/';
    if (!is_dir($gamesDir)) {
        mkdir($gamesDir, 0777, true);
    }

    // Helper function to call players API
    function callPlayersAPI($action, $data = []) {
        try {
            $postData = json_encode(array_merge(['action' => $action], $data));
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => 'Content-Type: application/json',
                    'content' => $postData,
                    'timeout' => 10
                ]
            ]);
            
            $result = @file_get_contents('players.php', false, $context);
            if ($result === false) {
                return ['success' => false, 'error' => 'Players API unavailable'];
            }
            
            $decoded = json_decode($result, true);
            return $decoded ?: ['success' => false, 'error' => 'Invalid players API response'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Players API error: ' . $e->getMessage()];
        }
    }

function generateRoomId() {
    return strtoupper(substr(md5(uniqid()), 0, 6));
}

function loadGame($roomId) {
    global $gamesDir;
    $file = $gamesDir . $roomId . '.json';
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

function saveGame($roomId, $gameData) {
    global $gamesDir;
    $file = $gamesDir . $roomId . '.json';
    file_put_contents($file, json_encode($gameData));
}

function cleanupOldGames() {
    global $gamesDir;
    $files = glob($gamesDir . '*.json');
    foreach ($files as $file) {
        if (filemtime($file) < time() - 3600) { // 1 hour old
            unlink($file);
        }
    }
}

    cleanupOldGames();

    switch ($action) {
        case 'create_room':
            $roomId = generateRoomId();
            $playerId = uniqid();
            $playerName = $input['playerName'] ?? 'Player 1';
            
            // Get or create player data
            $playerResult = callPlayersAPI('get_or_create_player', ['player_name' => $playerName]);
            $playerData = $playerResult['success'] ? $playerResult['player'] : null;
            
            $gameData = [
                'room_id' => $roomId,
                'board' => array_fill(0, 15, array_fill(0, 15, '')),
                'turn' => 'X',
                'players' => [
                    'X' => [
                        'id' => $playerId,
                        'name' => $playerName,
                        'rating' => $playerData ? $playerData['rating'] : 1000,
                        'connected' => true,
                        'last_seen' => time(),
                        'ready' => false
                    ]
                ],
                'status' => 'waiting', // waiting, ready, playing, finished
                'winner' => null,
                'game_start_time' => null,
                'notifications' => [],
                'created_at' => time(),
                'updated_at' => time()
            ];
            
            saveGame($roomId, $gameData);
            
            echo json_encode([
                'success' => true,
                'room_id' => $roomId,
                'player_id' => $playerId,
                'player_piece' => 'X',
                'player_data' => $playerData,
                'game_data' => $gameData
            ]);
            break;    case 'join_room':
        $roomId = $input['room_id'] ?? '';
        $playerName = $input['playerName'] ?? 'Player 2';
        
        $gameData = loadGame($roomId);
        if (!$gameData) {
            echo json_encode(['success' => false, 'error' => 'Room not found']);
            exit;
        }
        
        if (isset($gameData['players']['O'])) {
            echo json_encode(['success' => false, 'error' => 'Room is full']);
            exit;
        }
        
        // Get or create player data
        $playerResult = callPlayersAPI('get_or_create_player', ['player_name' => $playerName]);
        $playerData = $playerResult['success'] ? $playerResult['player'] : null;
        
        $playerId = uniqid();
        $gameData['players']['O'] = [
            'id' => $playerId,
            'name' => $playerName,
            'rating' => $playerData ? $playerData['rating'] : 1000,
            'connected' => true,
            'last_seen' => time(),
            'ready' => false
        ];
        
        // Add notification
        $gameData['notifications'][] = [
            'type' => 'player_joined',
            'message' => $playerName . ' đã tham gia phòng!',
            'timestamp' => time()
        ];
        
        $gameData['status'] = 'ready'; // Both players present, waiting for ready
        $gameData['updated_at'] = time();
        
        saveGame($roomId, $gameData);
        
        echo json_encode([
            'success' => true,
            'room_id' => $roomId,
            'player_id' => $playerId,
            'player_piece' => 'O',
            'player_data' => $playerData,
            'game_data' => $gameData
        ]);
        break;
        
    case 'player_ready':
        $roomId = $input['room_id'] ?? '';
        $playerId = $input['player_id'] ?? '';
        
        $gameData = loadGame($roomId);
        if (!$gameData) {
            echo json_encode(['success' => false, 'error' => 'Room not found']);
            exit;
        }
        
        // Mark player as ready
        foreach ($gameData['players'] as $piece => &$player) {
            if ($player['id'] === $playerId) {
                $player['ready'] = true;
                break;
            }
        }
        
        // Check if both players are ready
        $allReady = true;
        foreach ($gameData['players'] as $player) {
            if (!$player['ready']) {
                $allReady = false;
                break;
            }
        }
        
        if ($allReady && count($gameData['players']) === 2) {
            $gameData['status'] = 'playing';
            $gameData['game_start_time'] = time();
            
            // Add start notification
            $gameData['notifications'][] = [
                'type' => 'game_start',
                'message' => 'Trận đấu bắt đầu! Chúc may mắn!',
                'timestamp' => time()
            ];
        }
        
        $gameData['updated_at'] = time();
        saveGame($roomId, $gameData);
        
        echo json_encode(['success' => true, 'game_data' => $gameData]);
        break;
        
    case 'make_move':
        $roomId = $input['room_id'] ?? '';
        $playerId = $input['player_id'] ?? '';
        $row = $input['row'] ?? -1;
        $col = $input['col'] ?? -1;
        
        $gameData = loadGame($roomId);
        if (!$gameData) {
            echo json_encode(['success' => false, 'error' => 'Room not found']);
            exit;
        }
        
        // Validate player
        $playerPiece = null;
        foreach ($gameData['players'] as $piece => $player) {
            if ($player['id'] === $playerId) {
                $playerPiece = $piece;
                break;
            }
        }
        
        if (!$playerPiece) {
            echo json_encode(['success' => false, 'error' => 'Player not found']);
            exit;
        }
        
        if ($gameData['turn'] !== $playerPiece) {
            echo json_encode(['success' => false, 'error' => 'Not your turn']);
            exit;
        }
        
        if ($gameData['status'] !== 'playing' && $gameData['status'] !== 'ready') {
            echo json_encode(['success' => false, 'error' => 'Game not in playing state']);
            exit;
        }
        
        // If game is in ready state, auto-start when first move is made
        if ($gameData['status'] === 'ready') {
            $gameData['status'] = 'playing';
            $gameData['game_start_time'] = time();
            
            // Add start notification
            $gameData['notifications'][] = [
                'type' => 'game_start',
                'message' => 'Trận đấu bắt đầu! Chúc may mắn!',
                'timestamp' => time()
            ];
        }
        
        if ($gameData['board'][$row][$col] !== '') {
            echo json_encode(['success' => false, 'error' => 'Cell already occupied']);
            exit;
        }
        
        // Make move
        $gameData['board'][$row][$col] = $playerPiece;
        $gameData['turn'] = $playerPiece === 'X' ? 'O' : 'X';
        $gameData['updated_at'] = time();
        
        // Check win condition
        if (checkWin($gameData['board'], $playerPiece)) {
            $gameData['status'] = 'finished';
            $gameData['winner'] = $playerPiece;
            
            // Update ratings
            $player1Name = $gameData['players']['X']['name'];
            $player2Name = $gameData['players']['O']['name'];
            $result = $playerPiece === 'X' ? 'player1_win' : 'player2_win';
            
            $ratingResult = callPlayersAPI('update_ratings', [
                'player1_name' => $player1Name,
                'player2_name' => $player2Name,
                'result' => $result
            ]);
            
            if ($ratingResult['success']) {
                $gameData['rating_changes'] = $ratingResult['rating_changes'];
            }
            
        } elseif (isBoardFull($gameData['board'])) {
            $gameData['status'] = 'finished';
            $gameData['winner'] = 'draw';
            
            // Update ratings for draw
            $player1Name = $gameData['players']['X']['name'];
            $player2Name = $gameData['players']['O']['name'];
            
            $ratingResult = callPlayersAPI('update_ratings', [
                'player1_name' => $player1Name,
                'player2_name' => $player2Name,
                'result' => 'draw'
            ]);
            
            if ($ratingResult['success']) {
                $gameData['rating_changes'] = $ratingResult['rating_changes'];
            }
        }
        
        saveGame($roomId, $gameData);
        
        echo json_encode([
            'success' => true,
            'game_data' => $gameData
        ]);
        break;
        
    case 'get_game_state':
        $roomId = $input['room_id'] ?? '';
        $playerId = $input['player_id'] ?? '';
        
        $gameData = loadGame($roomId);
        if (!$gameData) {
            echo json_encode(['success' => false, 'error' => 'Room not found']);
            exit;
        }
        
        // Update last seen
        foreach ($gameData['players'] as $piece => &$player) {
            if ($player['id'] === $playerId) {
                $player['last_seen'] = time();
                $player['connected'] = true;
                break;
            }
        }
        
        saveGame($roomId, $gameData);
        
        echo json_encode([
            'success' => true,
            'game_data' => $gameData
        ]);
        break;
        
    case 'leave_room':
        $roomId = $input['room_id'] ?? '';
        $playerId = $input['player_id'] ?? '';
        
        $gameData = loadGame($roomId);
        if ($gameData) {
            foreach ($gameData['players'] as $piece => &$player) {
                if ($player['id'] === $playerId) {
                    $player['connected'] = false;
                    break;
                }
            }
            saveGame($roomId, $gameData);
        }
        
        echo json_encode(['success' => true]);
        break;
        
        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            break;
    }

} catch (Exception $e) {
    logRequest("Exception: " . $e->getMessage() . " in " . $e->getFile() . " line " . $e->getLine());
    echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
} catch (Error $e) {
    logRequest("Fatal Error: " . $e->getMessage() . " in " . $e->getFile() . " line " . $e->getLine());
    echo json_encode(['success' => false, 'error' => 'Fatal error occurred']);
}

function checkWin($board, $piece) {
    $N = count($board);
    $K = 5;
    $dirs = [[1,0],[0,1],[1,1],[1,-1]];
    
    for($i = 0; $i < $N; $i++) {
        for($j = 0; $j < $N; $j++) {
            if($board[$i][$j] !== $piece) continue;
            
            foreach($dirs as $d) {
                $dr = $d[0]; $dc = $d[1];
                $cnt = 0; $r = $i; $c = $j;
                
                while($r >= 0 && $c >= 0 && $r < $N && $c < $N && $board[$r][$c] === $piece) {
                    $cnt++;
                    $r += $dr;
                    $c += $dc;
                }
                
                if($cnt >= $K) return true;
            }
        }
    }
    return false;
}

function isBoardFull($board) {
    foreach($board as $row) {
        foreach($row as $cell) {
            if($cell === '') return false;
        }
    }
    return true;
}
?>