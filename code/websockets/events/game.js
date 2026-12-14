export const handleGameEvents = (io, socket) => {
  socket.on("join_game", (gameId) => {
    socket.join(`game_${gameId}`);
    console.log(`Utilizador ${socket.id} entrou na sala do jogo ${gameId}`);
  });

  // Notifica empate
  socket.on("offer_draw", (data) => {
    const { game_id } = data;

    socket.to(`game_${game_id}`).emit("draw_offered", {
      game_id,
    });
  });
};