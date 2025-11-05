<?php
// Save this file as index.php and run on a PHP-enabled web server (e.g., XAMPP, Laragon, or Apache+PHP).
// It serves the single-page Caro (Gomoku) game UI and sends the board to bot.php to get the bot's move.
?>

<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Cờ Caro - Người vs Bot</title>
  <!-- External stylesheet for modern UI -->
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="container">
    <div class="header">
      <div>
        <h1 class="title">🎯 Cờ Caro</h1>
        <p class="sub">Chơi với AI thông minh hoặc bạn bè</p>
      </div>
    </div>
    
    <div class="flex">
      <div class="left">
        <!-- Game Mode Selector -->
        <div id="mode-selector" class="panel section">
          <button id="mode-vs-bot" class="mode-btn active">🤖 vs Bot</button>
          <button id="mode-vs-player" class="mode-btn">👥 2 Người</button>
          <button id="mode-online" class="mode-btn">🌐 Online</button>
        </div>
        
        <div id="board" class="panel"></div>
        
        <div id="info" class="panel">Lượt: <span id="turn">Bạn (X)</span></div>
        
        <!-- Timer Container -->
        <div id="timer-container" class="panel">
          <div class="timer-label">Thời gian còn lại</div>
          <div id="timer-display" class="normal">30s</div>
          <div id="timer-progress">
            <div id="timer-bar" style="width: 100%"></div>
          </div>
        </div>
        
        <div class="controls panel">
          <button id="newBtn" class="btn primary">Chơi lại</button>
          <button id="undoBtn" class="btn ghost">Quay lại</button>
        </div>
      </div>
      
      <div class="right">
        <!-- Leaderboard -->
        <div id="leaderboard" class="panel" style="display:none;">
          <h3>🏆 Bảng xếp hạng (1050+ điểm)</h3>
          <div id="leaderboard-list">Đang tải...</div>
          <button id="refresh-leaderboard" class="btn-online">🔄 Cập nhật</button>
        </div>
        
        <!-- Online Mode Interface -->
        <div id="online-interface" class="panel">
          <div id="rating-info" style="display:none;">
            <div class="rating-display">⭐ Điểm: <span id="current-rating">1000</span></div>
            <div class="rank-display" id="current-rank">Chưa có xếp hạng</div>
          </div>
          
          <div class="section">
            <h3>🎮 Tạo phòng mới</h3>
            <div class="input-group">
              <input type="text" id="player-name-create" class="input" placeholder="Tên của bạn" maxlength="20">
              <button id="create-room-btn" class="btn-online">Tạo phòng</button>
            </div>
          </div>
          
          <div class="section">
            <h3>🚪 Tham gia phòng</h3>
            <div class="input-group">
              <input type="text" id="room-id-input" class="input" placeholder="Mã phòng (6 ký tự)" maxlength="6" style="text-transform: uppercase;">
              <input type="text" id="player-name-join" class="input" placeholder="Tên của bạn" maxlength="20">
              <button id="join-room-btn" class="btn-online">Tham gia</button>
            </div>
          </div>
          
          <div id="room-info" style="display:none;">
            <strong>Mã phòng:</strong> <span id="current-room-id"></span><br>
            <strong>Bạn là:</strong> <span id="your-piece"></span><br>
            <strong>Điểm của bạn:</strong> <span id="your-rating">1000</span><br>
            <button id="ready-btn" class="btn-ready">✅ Sẵn sàng</button>
            <button id="leave-room-btn" class="btn-online" style="background:#dc3545;">Rời phòng</button>
          </div>
          
          <div id="game-notifications"></div>
          <div id="player-status"></div>
          <div id="online-error" class="error-msg" style="display:none;"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Game Result Modal -->
  <div id="gameModal" class="modal">
    <div class="modal-content">
      <h2 id="modalTitle">Kết quả</h2>
      <div id="modalWinner" class="winner"></div>
      <div id="modalMessage" class="message"></div>
      <button id="modalNewGame" class="btn-primary">Chơi lại</button>
      <button id="modalClose" class="btn-secondary">Đóng</button>
    </div>
  </div>

  <script>
    const SIZE = 15;
    const TURN_TIME_LIMIT = 30; // seconds
    
    let board = Array.from({length: SIZE}, ()=>Array(SIZE).fill(''));
    let turn = 'X'; // X = người, O = bot/người 2
    let gameEnded = false;
    let winningCells = [];
    let turnStartTime = Date.now();
    let timerInterval = null;
    let timeLeft = TURN_TIME_LIMIT;
    let gameMode = 'vs-bot'; // 'vs-bot' or 'vs-player' or 'online'
    
    // Online mode variables
    let onlineRoomId = null;
    let onlinePlayerId = null;
    let onlinePlayerPiece = null;
    let onlinePollingInterval = null;
    let onlineGameData = null;
    let gameResultShown = false; // Flag to prevent showing result modal multiple times
    
    const boardEl = document.getElementById('board');
    const turnEl = document.getElementById('turn');
    const newBtn = document.getElementById('newBtn');
    const undoBtn = document.getElementById('undoBtn');
    const modal = document.getElementById('gameModal');
    const modalTitle = document.getElementById('modalTitle');
    const modalWinner = document.getElementById('modalWinner');
    const modalMessage = document.getElementById('modalMessage');
    const modalNewGame = document.getElementById('modalNewGame');
    const modalClose = document.getElementById('modalClose');
    const timerDisplay = document.getElementById('timer-display');
    const timerBar = document.getElementById('timer-bar');
    const modeBotBtn = document.getElementById('mode-vs-bot');
    const modePlayerBtn = document.getElementById('mode-vs-player');
    const modeOnlineBtn = document.getElementById('mode-online');
    const onlineInterface = document.getElementById('online-interface');
    const createRoomBtn = document.getElementById('create-room-btn');
    const joinRoomBtn = document.getElementById('join-room-btn');
    const leaveRoomBtn = document.getElementById('leave-room-btn');
    const playerNameCreate = document.getElementById('player-name-create');
    const playerNameJoin = document.getElementById('player-name-join');
    const roomIdInput = document.getElementById('room-id-input');
    const currentRoomId = document.getElementById('current-room-id');
    const yourPiece = document.getElementById('your-piece');
    const playerStatus = document.getElementById('player-status');
    const roomInfo = document.getElementById('room-info');
    const onlineError = document.getElementById('online-error');
    const leaderboardEl = document.getElementById('leaderboard');
    const leaderboardList = document.getElementById('leaderboard-list');
    const refreshLeaderboardBtn = document.getElementById('refresh-leaderboard');
    const ratingInfo = document.getElementById('rating-info');
    const currentRating = document.getElementById('current-rating');
    const currentRank = document.getElementById('current-rank');
    const yourRating = document.getElementById('your-rating');
    const readyBtn = document.getElementById('ready-btn');
    const gameNotifications = document.getElementById('game-notifications');
    let history = [];

    function getPlayerName(piece) {
      if(gameMode === 'vs-bot') {
        return piece === 'X' ? 'Bạn' : 'Bot';
      } else {
        return piece === 'X' ? 'Người chơi 1' : 'Người chơi 2';
      }
    }

    function updateTurnDisplay() {
      if(gameMode === 'online' && onlineGameData) {
        const currentPlayer = onlineGameData.players[onlineGameData.turn];
        const isMyTurn = onlineGameData.turn === onlinePlayerPiece;
        turnEl.textContent = isMyTurn ? `Lượt của bạn (${onlinePlayerPiece})` : 
                           `Lượt của ${currentPlayer.name} (${onlineGameData.turn})`;
      } else {
        const playerName = getPlayerName(turn);
        const symbol = `(${turn})`;
        turnEl.textContent = `${playerName} ${symbol}`;
      }
    }

    // Online API functions
    async function callOnlineAPI(action, data = {}) {
      try {
        const response = await fetch('online.php', {
          method: 'POST',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({action, ...data})
        });
        
        const text = await response.text();
        
        // Check if response is valid JSON
        try {
          return JSON.parse(text);
        } catch (parseError) {
          console.error('Invalid JSON response:', text);
          return {success: false, error: 'Server returned invalid response'};
        }
      } catch (error) {
        console.error('Online API error:', error);
        return {success: false, error: 'Connection failed'};
      }
    }

    async function callPlayersAPI(action, data = {}) {
      try {
        const response = await fetch('players.php', {
          method: 'POST',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({action, ...data})
        });
        
        const text = await response.text();
        
        // Check if response is valid JSON
        try {
          return JSON.parse(text);
        } catch (parseError) {
          console.error('Invalid JSON response:', text);
          return {success: false, error: 'Players API returned invalid response'};
        }
      } catch (error) {
        console.error('Players API error:', error);
        return {success: false, error: 'Connection failed'};
      }
    }

    async function loadLeaderboard() {
      const result = await callPlayersAPI('get_leaderboard');
      if (result.success) {
        displayLeaderboard(result.leaderboard);
      }
    }

    function displayLeaderboard(leaderboard) {
      if (leaderboard.length === 0) {
        leaderboardList.innerHTML = '<div style="text-align:center;color:#666;">Chưa có người chơi nào đủ 1050 điểm</div>';
        return;
      }

      let html = '';
      leaderboard.forEach((player, index) => {
        const rank = index + 1;
        const medal = rank === 1 ? '🥇' : rank === 2 ? '🥈' : rank === 3 ? '🥉' : '';
        html += `
          <div class="leaderboard-item">
            <div class="leaderboard-rank">${medal}${rank}</div>
            <div class="leaderboard-name">${player.name}</div>
            <div class="leaderboard-rating">${player.rating}</div>
          </div>
        `;
      });
      leaderboardList.innerHTML = html;
    }

    async function updatePlayerRating(playerName) {
      console.log('Updating player rating for:', playerName);
      const result = await callPlayersAPI('get_player_stats', {player_name: playerName});
      console.log('Player stats result:', result);
      
      if (result.success) {
        const player = result.player;
        currentRating.textContent = player.rating;
        yourRating.textContent = player.rating;
        
        if (result.rank) {
          currentRank.textContent = `Xếp hạng: #${result.rank}`;
        } else if (result.qualified_for_ranking) {
          currentRank.textContent = 'Chưa vào top 10';
        } else {
          currentRank.textContent = `Cần ${1050 - player.rating} điểm để vào bảng xếp hạng`;
        }
        
        ratingInfo.style.display = 'block';
        return player;
      }
      return null;
    }

    async function createRoom() {
      const playerName = playerNameCreate.value.trim();
      if (!playerName) {
        showOnlineError('Vui lòng nhập tên của bạn');
        return;
      }

      console.log('Creating room for player:', playerName);

      // Update player rating first
      const playerRating = await updatePlayerRating(playerName);
      if (!playerRating) {
        showOnlineError('Không thể tải thông tin người chơi');
        return;
      }

      console.log('Player rating loaded:', playerRating);

      const result = await callOnlineAPI('create_room', {playerName});
      console.log('Create room result:', result);
      
      if (result.success) {
        onlineRoomId = result.room_id;
        onlinePlayerId = result.player_id;
        onlinePlayerPiece = result.player_piece;
        onlineGameData = result.game_data;
        gameResultShown = false; // Reset for new game
        
        console.log('Room created successfully:', result);
        showRoomInfo();
        startOnlinePolling();
        updateOnlineGameState();
        
        // Show success message
        showOnlineError(`✅ Phòng ${result.room_id} đã được tạo! Chia sẻ mã này với bạn bè.`);
      } else {
        showOnlineError(result.error || 'Không thể tạo phòng');
      }
    }

    async function joinRoom() {
      const roomId = roomIdInput.value.trim().toUpperCase();
      const playerName = playerNameJoin.value.trim();
      
      if (!roomId || !playerName) {
        showOnlineError('Vui lòng nhập đầy đủ thông tin');
        return;
      }

      // Update player rating first
      await updatePlayerRating(playerName);

      const result = await callOnlineAPI('join_room', {room_id: roomId, playerName});
      console.log('Join room result:', result);
      
      if (result.success) {
        onlineRoomId = result.room_id;
        onlinePlayerId = result.player_id;
        onlinePlayerPiece = result.player_piece;
        onlineGameData = result.game_data;
        gameResultShown = false; // Reset for new game
        
        console.log('Joined room successfully:', result);
        showRoomInfo();
        startOnlinePolling();
        updateOnlineGameState();
        
        // Show success message
        showOnlineError('✅ Đã tham gia phòng thành công! Có thể bắt đầu chơi ngay.');
      } else {
        showOnlineError(result.error || 'Không thể tham gia phòng');
      }
    }

    async function leaveRoom() {
      if (onlineRoomId && onlinePlayerId) {
        await callOnlineAPI('leave_room', {
          room_id: onlineRoomId,
          player_id: onlinePlayerId
        });
      }
      
      stopOnlinePolling();
      resetOnlineState();
      hideRoomInfo();
    }

    async function playerReady() {
      if (!onlineRoomId || !onlinePlayerId) return;
      
      const result = await callOnlineAPI('player_ready', {
        room_id: onlineRoomId,
        player_id: onlinePlayerId
      });
      
      if (result.success) {
        onlineGameData = result.game_data;
        updateOnlineGameState();
        readyBtn.disabled = true;
        readyBtn.textContent = '✅ Đã sẵn sàng';
      }
    }

    async function makeOnlineMove(row, col) {
      if (!onlineRoomId || !onlinePlayerId) return false;
      
      const result = await callOnlineAPI('make_move', {
        room_id: onlineRoomId,
        player_id: onlinePlayerId,
        row: row,
        col: col
      });
      
      if (result.success) {
        onlineGameData = result.game_data;
        updateOnlineGameState();
        return true;
      } else {
        showOnlineError(result.error);
        return false;
      }
    }

    function startOnlinePolling() {
      if (onlinePollingInterval) clearInterval(onlinePollingInterval);
      
      onlinePollingInterval = setInterval(async () => {
        if (!onlineRoomId || !onlinePlayerId) return;
        
        const result = await callOnlineAPI('get_game_state', {
          room_id: onlineRoomId,
          player_id: onlinePlayerId
        });
        
        if (result.success) {
          onlineGameData = result.game_data;
          updateOnlineGameState();
          updatePlayerStatus();
        }
      }, 1000); // Poll every second
    }

    function stopOnlinePolling() {
      if (onlinePollingInterval) {
        clearInterval(onlinePollingInterval);
        onlinePollingInterval = null;
      }
    }

    function updateOnlineGameState() {
      if (!onlineGameData) return;
      
      // Update board
      board = onlineGameData.board;
      turn = onlineGameData.turn;
      
      // Update notifications
      updateNotifications();
      
      // Check game status
      if (onlineGameData.status === 'finished') {
        gameEnded = true;
        stopTimer();
        
        // Only show result once
        if (!gameResultShown) {
          gameResultShown = true;
          stopOnlinePolling(); // Stop polling when game ends
          
          // Show rating changes if available
          if (onlineGameData.rating_changes) {
            showRatingChanges(onlineGameData.rating_changes);
          }
          
          if (onlineGameData.winner === 'draw') {
            endGame('draw');
          } else {
            endGame(onlineGameData.winner);
          }
        }
      } else {
        gameEnded = false;
        
        // Handle timer for online mode
        const isMyTurn = turn === onlinePlayerPiece;
        const canPlay = onlineGameData.status === 'playing' || 
                       (onlineGameData.status === 'ready' && Object.keys(onlineGameData.players).length === 2);
        
        if (isMyTurn && canPlay) {
          startTimer();
        } else {
          stopTimer();
          updateTimerDisplay();
        }
      }
      
      updateTurnDisplay();
      render();
    }

    function updateNotifications() {
      if (!onlineGameData.notifications) return;
      
      let html = '';
      onlineGameData.notifications.slice(-3).forEach(notification => {
        html += `<div class="notification">${notification.message}</div>`;
      });
      gameNotifications.innerHTML = html;
    }

    function showRatingChanges(changes) {
      const myPiece = onlinePlayerPiece;
      const myChange = myPiece === 'X' ? changes.player1 : changes.player2;
      
      const changeText = myChange.change > 0 ? `+${myChange.change}` : `${myChange.change}`;
      const changeColor = myChange.change > 0 ? '#28a745' : '#dc3545';
      
      showOnlineError(`Điểm của bạn: ${myChange.old_rating} → ${myChange.new_rating} (${changeText})`);
      
      // Update rating display
      setTimeout(() => {
        updatePlayerRating(myChange.name);
        loadLeaderboard();
      }, 2000);
    }

    function showOnlineError(message) {
      console.error('Online error:', message);
      onlineError.textContent = message;
      onlineError.style.display = 'block';
      setTimeout(() => {
        onlineError.style.display = 'none';
      }, 8000); // Show error longer for debugging
    }

    function showRoomInfo() {
      currentRoomId.textContent = onlineRoomId;
      yourPiece.textContent = onlinePlayerPiece === 'X' ? 'Người chơi 1 (X)' : 'Người chơi 2 (O)';
      roomInfo.style.display = 'block';
      
      // Hide create/join sections
      createRoomBtn.disabled = true;
      joinRoomBtn.disabled = true;
      playerNameCreate.disabled = true;
      playerNameJoin.disabled = true;
      roomIdInput.disabled = true;
    }

    function hideRoomInfo() {
      roomInfo.style.display = 'none';
      playerStatus.textContent = '';
      
      // Enable create/join sections
      createRoomBtn.disabled = false;
      joinRoomBtn.disabled = false;
      playerNameCreate.disabled = false;
      playerNameJoin.disabled = false;
      roomIdInput.disabled = false;
    }

    function resetOnlineState() {
      onlineRoomId = null;
      onlinePlayerId = null;
      onlinePlayerPiece = null;
      onlineGameData = null;
      gameResultShown = false; // Reset result flag
    }

    function updatePlayerStatus() {
      if (!onlineGameData) return;
      
      const players = onlineGameData.players;
      let statusText = '';
      
      if (onlineGameData.status === 'waiting') {
        statusText = `<span class="waiting-animation">Đang chờ người chơi thứ 2</span>`;
      } else if (onlineGameData.status === 'ready') {
        const player1Ready = players.X?.ready || false;
        const player2Ready = players.O?.ready || false;
        
        statusText = `🎮 ${players.X.name} (${players.X.rating}) vs ${players.O.name} (${players.O.rating})`;
        
        // Show game can start message
        if (Object.keys(players).length === 2) {
          statusText += '<br><strong style="color:#28a745;">✅ Có thể bắt đầu chơi! Người chơi đầu tiên đánh sẽ bắt đầu game.</strong>';
          readyBtn.style.display = 'none'; // Hide ready button, game can start
        } else {
          statusText += '<br><small>Chờ cả hai người chơi sẵn sàng...</small>';
          
          // Show ready button if not ready yet
          const myPlayer = players[onlinePlayerPiece];
          if (!myPlayer.ready) {
            readyBtn.style.display = 'inline-block';
            readyBtn.disabled = false;
            readyBtn.textContent = '✅ Sẵn sàng';
          } else {
            readyBtn.textContent = '✅ Đã sẵn sàng';
            readyBtn.disabled = true;
          }
        }
        
      } else if (onlineGameData.status === 'playing') {
        const player1 = players.X ? `${players.X.name} (${players.X.rating})` : 'Đang chờ...';
        const player2 = players.O ? `${players.O.name} (${players.O.rating})` : 'Đang chờ...';
        statusText = `🎮 ${player1} vs ${player2}`;
        readyBtn.style.display = 'none';
        
      } else if (onlineGameData.status === 'finished') {
        const winnerName = onlineGameData.winner === 'draw' ? 'Hòa' : 
                          players[onlineGameData.winner]?.name || 'Unknown';
        statusText = `🏆 Kết thúc: ${winnerName}`;
        readyBtn.style.display = 'none';
      }
      
      playerStatus.innerHTML = statusText;
    }

    function startTimer() {
      turnStartTime = Date.now();
      timeLeft = TURN_TIME_LIMIT;
      
      if(timerInterval) clearInterval(timerInterval);
      
      timerInterval = setInterval(() => {
        const elapsed = Math.floor((Date.now() - turnStartTime) / 1000);
        timeLeft = Math.max(0, TURN_TIME_LIMIT - elapsed);
        
        updateTimerDisplay();
        
        if(timeLeft <= 0) {
          handleTimeOut();
        }
      }, 100);
      
      updateTimerDisplay();
    }

    function updateTimerDisplay() {
      if(gameEnded) {
        timerDisplay.textContent = '--';
        timerDisplay.className = 'normal';
        timerBar.style.width = '0%';
        return;
      }
      
      timerDisplay.textContent = timeLeft + 's';
      const percentage = (timeLeft / TURN_TIME_LIMIT) * 100;
      timerBar.style.width = percentage + '%';
      
      // Update timer visual state
      timerDisplay.className = timeLeft <= 5 ? 'danger' : 
                              timeLeft <= 10 ? 'warning' : 'normal';
    }

    function handleTimeOut() {
      clearInterval(timerInterval);
      
      if(!gameEnded) {
        if(gameMode === 'vs-bot') {
          // In vs-bot mode, player timeout means bot wins
          endGame('timeout-bot');
        } else {
          // In vs-player mode, current player loses, other player wins
          const winner = turn === 'X' ? 'O' : 'X';
          endGame('timeout-player', [], winner);
        }
      }
    }

    function stopTimer() {
      if(timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
      }
    }

    function render(){
      boardEl.innerHTML = '';
      boardEl.style.gridTemplateColumns = `repeat(${SIZE}, var(--cell))`;
      for(let r=0;r<SIZE;r++){
        for(let c=0;c<SIZE;c++){
          const cell = document.createElement('div');
          cell.className = 'cell';
          if(gameEnded) cell.classList.add('disabled');
          cell.dataset.r = r; cell.dataset.c = c;
          const val = board[r][c];
          if(val){ 
            cell.classList.add(val.toLowerCase()); 
            cell.textContent = val; 
          }
          // Highlight winning cells
          if(winningCells.some(pos => pos.r === r && pos.c === c)){
            cell.classList.add('winning');
          }
          cell.addEventListener('click', onCellClick);
          boardEl.appendChild(cell);
        }
      }
    }

    function onCellClick(e){
      const r = +e.currentTarget.dataset.r;
      const c = +e.currentTarget.dataset.c;
      if(board[r][c] || gameEnded) return;
      
      if(gameMode === 'online') {
        // Online mode - allow moves in 'ready' or 'playing' state
        if(!onlineRoomId || !onlinePlayerId || turn !== onlinePlayerPiece) return;
        if(!onlineGameData || (onlineGameData.status !== 'ready' && onlineGameData.status !== 'playing')) return;
        if(onlineGameData.status === 'ready' && Object.keys(onlineGameData.players).length < 2) return;
        
        makeOnlineMove(r, c);
        return;
      }
      
      // In vs-bot mode, only allow player X to click
      if(gameMode === 'vs-bot' && turn !== 'X') return;
      
      stopTimer(); // Stop current timer
      makeMove(r,c,turn);
      const winResult = checkWin(board,turn);
      if(winResult.hasWin){ 
        endGame(turn, winResult.winningLine);
        return; 
      }
      
      // Check for draw
      if(isBoardFull()){
        endGame('draw');
        return;
      }
      
      if(gameMode === 'vs-bot') {
        // Bot mode logic
        turn = 'O'; 
        turnEl.textContent = 'Bot đang suy nghĩ...';
        updateTimerDisplay(); // Hide timer during bot turn
        
        setTimeout(() => {
          fetch('bot.php',{
            method:'POST',headers:{'Content-Type':'application/json'},
            body: JSON.stringify({board: board})
          }).then(r=>r.json()).then(data=>{
            if(data.move){
              makeMove(data.move.r,data.move.c,'O');
              const winResult = checkWin(board,'O');
              if(winResult.hasWin){ 
                endGame('O', winResult.winningLine);
                return; 
              }
              
              if(isBoardFull()){
                endGame('draw');
                return;
              }
            }
            turn = 'X'; 
            updateTurnDisplay();
            startTimer();
          }).catch(err=>{
            console.error(err);
            turn = 'X'; 
            turnEl.textContent = 'Bạn (X) — Lỗi kết nối với bot';
            startTimer();
          });
        }, 300);
      } else {
        // Player vs Player mode
        turn = turn === 'X' ? 'O' : 'X';
        updateTurnDisplay();
        startTimer(); // Start timer for next player
      }
    }

    function makeMove(r,c,piece){
      history.push(JSON.parse(JSON.stringify(board)));
      board[r][c] = piece;
      render();
    }

    function checkWin(bd, piece){
      const N = bd.length; const K = 5;
      function inRange(i,j){return i>=0&&j>=0&&i<N&&j<N}
      const dirs = [[1,0],[0,1],[1,1],[1,-1]];
      
      for(let i=0;i<N;i++){
        for(let j=0;j<N;j++){
          if(bd[i][j] !== piece) continue;
          for(const [dr,dc] of dirs){
            let cnt=0; let r=i,c=j;
            const line = [];
            while(inRange(r,c) && bd[r][c]===piece){
              cnt++; 
              line.push({r,c});
              r+=dr; c+=dc;
            }
            if(cnt>=K) return {hasWin: true, winningLine: line};
          }
        }
      }
      return {hasWin: false, winningLine: []};
    }

    function isBoardFull(){
      for(let i=0;i<SIZE;i++){
        for(let j=0;j<SIZE;j++){
          if(board[i][j] === '') return false;
        }
      }
      return true;
    }

    function endGame(winner, winLine = [], timeoutWinner = null){
      gameEnded = true;
      winningCells = winLine;
      stopTimer();
      render();
      
      let title, winnerIcon, message;
      
      if(gameMode === 'online' && onlineGameData) {
        // Online mode - use player names
        const players = onlineGameData.players;
        if(winner === 'X' || winner === 'O'){
          const winnerPlayer = players[winner];
          const loserPlayer = players[winner === 'X' ? 'O' : 'X'];
          title = '🎉 Chúc mừng!';
          winnerIcon = '🏆';
          message = `${winnerPlayer.name} đã thắng ${loserPlayer.name}!`;
        } else {
          title = '🤝 Hòa';
          winnerIcon = '⚖️';
          message = `${players.X.name} hòa với ${players.O.name}!`;
        }
      } else {
        // Offline modes
        if(winner === 'X' || winner === 'O'){
          const playerName = getPlayerName(winner);
          title = '🎉 Chúc mừng!';
          winnerIcon = '🏆';
          message = `${playerName} đã thắng!`;
        } else if(winner === 'timeout-bot'){
          title = '⏰ Hết thời gian';
          winnerIcon = '⏰';
          message = 'Bạn đã hết thời gian! Bot thắng!';
          winner = 'O'; // Set for display
        } else if(winner === 'timeout-player'){
          const winnerName = getPlayerName(timeoutWinner);
          const loserName = getPlayerName(turn);
          title = '⏰ Hết thời gian';
          winnerIcon = '⏰';
          message = `${loserName} hết thời gian! ${winnerName} thắng!`;
          winner = timeoutWinner;
        } else {
          title = '🤝 Hòa';
          winnerIcon = '⚖️';
          message = 'Bàn cờ đã đầy! Không ai thắng!';
        }
      }
      
      modalTitle.textContent = title;
      modalWinner.textContent = winnerIcon;
      modalMessage.textContent = message;
      modal.style.display = 'block';
      
      let displayName;
      if (winner === 'draw') {
        displayName = 'Hòa!';
      } else if (typeof winner === 'string' && winner.indexOf('timeout') !== -1) {
        displayName = 'Hết thời gian!';
      } else if (gameMode === 'online' && onlineGameData) {
        displayName = `${onlineGameData.players[winner]?.name || 'Unknown'} thắng!`;
      } else {
        displayName = `${getPlayerName(winner)} thắng!`;
      }
      turnEl.textContent = displayName;
    }

    function newGame(){
      board = Array.from({length: SIZE}, ()=>Array(SIZE).fill(''));
      history = [];
      turn = 'X'; 
      gameEnded = false;
      gameResultShown = false; // Reset result flag
      winningCells = [];
      updateTurnDisplay(); 
      modal.style.display = 'none';
      
      // If in online mode, restart polling
      if(gameMode === 'online' && onlineRoomId) {
        startOnlinePolling();
      }
      
      render();
      if(gameMode !== 'online') {
        startTimer(); // Start timer for offline modes
      }
    }

    // Mode selector event listeners
    modeBotBtn.addEventListener('click', () => {
      if(gameMode === 'online') leaveRoom();
      gameMode = 'vs-bot';
      modeBotBtn.classList.add('active');
      modePlayerBtn.classList.remove('active');
      modeOnlineBtn.classList.remove('active');
      onlineInterface.classList.remove('show');
      leaderboardEl.style.display = 'none';
      ratingInfo.style.display = 'none';
      newGame(); // Restart game in new mode
    });

    modePlayerBtn.addEventListener('click', () => {
      if(gameMode === 'online') leaveRoom();
      gameMode = 'vs-player';
      modePlayerBtn.classList.add('active');
      modeBotBtn.classList.remove('active');
      modeOnlineBtn.classList.remove('active');
      onlineInterface.classList.remove('show');
      leaderboardEl.style.display = 'none';
      ratingInfo.style.display = 'none';
      newGame(); // Restart game in new mode
    });

    modeOnlineBtn.addEventListener('click', () => {
      gameMode = 'online';
      modeOnlineBtn.classList.add('active');
      modeBotBtn.classList.remove('active');
      modePlayerBtn.classList.remove('active');
      onlineInterface.classList.add('show');
      leaderboardEl.style.display = 'block';
      stopTimer();
      updateTimerDisplay();
      loadLeaderboard();
    });

    // Event listeners
    newBtn.addEventListener('click', newGame);
    modalNewGame.addEventListener('click', newGame);
    modalClose.addEventListener('click', () => modal.style.display = 'none');

    // Online event listeners
    createRoomBtn.addEventListener('click', createRoom);
    joinRoomBtn.addEventListener('click', joinRoom);
    leaveRoomBtn.addEventListener('click', leaveRoom);
    readyBtn.addEventListener('click', playerReady);
    refreshLeaderboardBtn.addEventListener('click', loadLeaderboard);
    
    // Format room ID input
    roomIdInput.addEventListener('input', (e) => {
      e.target.value = e.target.value.toUpperCase();
    });

    undoBtn.addEventListener('click', ()=>{
      if(history.length===0 || gameEnded) return;
      board = history.pop();
      turn = 'X'; 
      updateTurnDisplay(); 
      render();
      startTimer(); // Restart timer after undo
    });

    // Close modal when clicking outside
    window.addEventListener('click', (e) => {
      if(e.target === modal) modal.style.display = 'none';
    });

    render();
    updateTurnDisplay();
    startTimer(); // Start timer for initial game
  </script>
</body>
</html>
