<?php
header('Content-Type: application/json');
$input = json_decode(file_get_contents('php://input'), true);
if(!$input || !isset($input['board'])){
    echo json_encode(['error'=>'invalid input']); exit;
}
$board = $input['board'];
$N = count($board);

function inRange($r,$c,$N){return $r>=0 && $c>=0 && $r<$N && $c<$N;}

function check_win_grid($b,$piece){
    $N = count($b); $K=5;
    $dirs = [[1,0],[0,1],[1,1],[1,-1]];
    for($i=0;$i<$N;$i++){
        for($j=0;$j<$N;$j++){
            if($b[$i][$j] !== $piece) continue;
            foreach($dirs as $d){
                $dr=$d[0]; $dc=$d[1]; $cnt=0; $r=$i; $c=$j;
                while(inRange($r,$c,$N) && $b[$r][$c]===$piece){$cnt++; $r+=$dr; $c+=$dc;}
                if($cnt>=$K) return true;
            }
        }
    }
    return false;
}

// Advanced pattern evaluation
function evaluatePattern($board, $r, $c, $piece, $dr, $dc) {
    $N = count($board);
    $score = 0;
    $consecutive = 0;
    $openEnds = 0;
    
    // Check in positive direction
    $tr = $r; $tc = $c;
    while(inRange($tr, $tc, $N) && $board[$tr][$tc] === $piece) {
        $consecutive++;
        $tr += $dr; $tc += $dc;
    }
    if(inRange($tr, $tc, $N) && $board[$tr][$tc] === '') $openEnds++;
    
    // Check in negative direction  
    $tr = $r - $dr; $tc = $c - $dc;
    while(inRange($tr, $tc, $N) && $board[$tr][$tc] === $piece) {
        $consecutive++;
        $tr -= $dr; $tc -= $dc;
    }
    if(inRange($tr, $tc, $N) && $board[$tr][$tc] === '') $openEnds++;
    
    // Score based on pattern strength
    if($consecutive >= 5) return 100000; // Win
    if($consecutive == 4) {
        return $openEnds > 0 ? 10000 : 1000; // 4 in a row
    }
    if($consecutive == 3) {
        return $openEnds == 2 ? 1000 : ($openEnds == 1 ? 100 : 10);
    }
    if($consecutive == 2) {
        return $openEnds == 2 ? 100 : ($openEnds == 1 ? 10 : 1);
    }
    
    return $consecutive * $openEnds;
}

function evaluatePosition($board, $r, $c, $piece) {
    $N = count($board);
    $dirs = [[1,0],[0,1],[1,1],[1,-1]];
    $totalScore = 0;
    
    foreach($dirs as $d) {
        $totalScore += evaluatePattern($board, $r, $c, $piece, $d[0], $d[1]);
    }
    
    // Add positional bonus (prefer center)
    $centerBonus = max(0, 15 - abs($r - $N/2) - abs($c - $N/2));
    $totalScore += $centerBonus;
    
    return $totalScore;
}

function find_move($b, $bot='O', $opp='X'){
    $N = count($b);
    
    // 1. Check if bot can win immediately
    for($i=0;$i<$N;$i++) {
        for($j=0;$j<$N;$j++) {
            if($b[$i][$j]==''){
                $b[$i][$j]=$bot;
                if(check_win_grid($b,$bot)) {
                    return ['r'=>$i,'c'=>$j];
                }
                $b[$i][$j]='';
            }
        }
    }
    
    // 2. Block opponent's winning move
    for($i=0;$i<$N;$i++) {
        for($j=0;$j<$N;$j++) {
            if($b[$i][$j]==''){
                $b[$i][$j]=$opp;
                if(check_win_grid($b,$opp)) {
                    return ['r'=>$i,'c'=>$j];
                }
                $b[$i][$j]='';
            }
        }
    }
    
    // 3. Look for critical threats (4 in a row with open ends)
    $criticalMoves = [];
    for($i=0;$i<$N;$i++) {
        for($j=0;$j<$N;$j++) {
            if($b[$i][$j]==''){
                // Check if this move creates/blocks a serious threat
                $botScore = evaluatePosition($b, $i, $j, $bot);
                $oppScore = evaluatePosition($b, $i, $j, $opp);
                
                if($botScore >= 1000 || $oppScore >= 1000) {
                    $criticalMoves[] = ['r'=>$i, 'c'=>$j, 'score'=>$botScore + $oppScore];
                }
            }
        }
    }
    
    if(!empty($criticalMoves)) {
        usort($criticalMoves, function($a, $b) { return $b['score'] - $a['score']; });
        return ['r'=>$criticalMoves[0]['r'], 'c'=>$criticalMoves[0]['c']];
    }
    
    // 4. Advanced position evaluation
    $bestMoves = [];
    for($i=0;$i<$N;$i++){
        for($j=0;$j<$N;$j++){
            if($b[$i][$j] != '') continue;
            
            // Skip moves too far from existing pieces (optimization)
            $hasNearby = false;
            for($di=-2; $di<=2; $di++) {
                for($dj=-2; $dj<=2; $dj++) {
                    $ni = $i + $di; $nj = $j + $dj;
                    if(inRange($ni, $nj, $N) && $b[$ni][$nj] != '') {
                        $hasNearby = true;
                        break 2;
                    }
                }
            }
            if(!$hasNearby && !empty($bestMoves)) continue;
            
            $botScore = evaluatePosition($b, $i, $j, $bot);
            $oppScore = evaluatePosition($b, $i, $j, $opp);
            $totalScore = $botScore + $oppScore * 0.9; // Slightly prefer offense
            
            $bestMoves[] = ['r'=>$i, 'c'=>$j, 'score'=>$totalScore];
        }
    }
    
    if(!empty($bestMoves)) {
        // Sort by score and add some randomness to top moves
        usort($bestMoves, function($a, $b) { return $b['score'] - $a['score']; });
        
        // Choose from top 3 moves with some randomness
        $topCount = min(3, count($bestMoves));
        $maxScore = $bestMoves[0]['score'];
        $topMoves = [];
        
        for($i = 0; $i < $topCount; $i++) {
            if($bestMoves[$i]['score'] >= $maxScore * 0.8) {
                $topMoves[] = $bestMoves[$i];
            }
        }
        
        $chosen = $topMoves[array_rand($topMoves)];
        return ['r'=>$chosen['r'], 'c'=>$chosen['c']];
    }
    
    // 5. Fallback: center or random
    $empties=[];
    for($i=0;$i<$N;$i++) {
        for($j=0;$j<$N;$j++) {
            if($b[$i][$j]=='') $empties[]=['r'=>$i,'c'=>$j];
        }
    }
    
    if(count($empties)>0) {
        // Prefer center positions
        $center = intval($N/2);
        foreach($empties as $empty) {
            if(abs($empty['r'] - $center) <= 1 && abs($empty['c'] - $center) <= 1) {
                return $empty;
            }
        }
        return $empties[array_rand($empties)];
    }
    
    return null;
}

$move = find_move($board,'O','X');
echo json_encode(['move'=>$move]);
?>