import express from "express";
import http from "http";
import { server, serverStart } from "./server.js";

const app = express();
app.use(express.json());

// ROTA QUE O LARAVEL VAI CHAMAR
app.post("/broadcast-move", (req, res) => {
  const { gameId, boardState, currentTurn, event } = req.body;
  
  if (server.io) {
    // Envia o tabuleiro novo para todos na sala
    server.io.to(`game_${gameId}`).emit("move_made", {
      board_state: boardState,
      current_turn: currentTurn,
    });
  }
  res.status(200).json({ message: "Broadcast enviado" });
});

const httpServer = http.createServer(app);
const PORT = process.env.PORT || 3000;

// Inicia o Socket.io usando o mesmo servidor HTTP do Express
serverStart(httpServer);

httpServer.listen(PORT, () => {
  console.log(`Express + Socket.io server running on port ${PORT}`);
  console.log("Waiting for connections...");
});