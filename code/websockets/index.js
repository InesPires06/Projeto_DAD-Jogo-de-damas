import express from "express";
import http from "http";
import { server, serverStart } from "./server.js";

const app = express();
app.use(express.json());
const httpServer = http.createServer(app);

app.post("/broadcast-move", (req, res) => {
  const { gameId, boardState, currentTurn, event, player2_name, winner_id  } = req.body;

  if (server.io) {
    // Envia o novo tabuleiro para todos os que estão na sala (jogadores e espetadores)
    server.io.to(`game_${gameId}`).emit(event || "move_made", {
      board_state: boardState,
      current_turn: currentTurn,
      player2_name: player2_name,
      winner_id: winner_id
    });
  }

  res.status(200).json({ message: "Broadcast enviado com sucesso!" });
});

const PORT = process.env.PORT || 3000;

serverStart(httpServer);

httpServer.listen(PORT, () => {
  console.log(`Express + Socket.io server running on port ${PORT}`);
  console.log("Waiting for connections...");
});