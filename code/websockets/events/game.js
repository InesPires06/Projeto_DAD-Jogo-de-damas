export const handleGameEvents = (io, socket) => {
  socket.on("join_game", (gameId) => {
    socket.join(`game_${gameId}`);
<<<<<<< HEAD
    console.log(`Utilizador ${socket.id} entrou na sala game_${gameId}`);
=======
    console.log(`Utilizador ${socket.id} entrou na sala do jogo ${gameId}`);
>>>>>>> main
  });
};