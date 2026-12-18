import express from "express";
import http from "http";
import { server, serverStart } from "./server.js";

const app = express();
app.use(express.json());

const httpServer = http.createServer(app);

app.post("/broadcast-move", (req, res) => {
  const { gameId, ...data } = req.body;

  if (server.io) {
    // Utilizador banido
    if (data.event === "user_banned") {
      server.io.emit("user_banned", {
        userId: data.userId,
      });
    }

    // Novo jogo criado: atualizar todos os Lobbies
    if (data.event === "game_created") {
      server.io.emit("game_created", {
        game_id: String(gameId),
      });
    }

    // Restantes eventos: enviar apenas aos jogadores da partida
    else {
      server.io.to(`game_${gameId}`).emit(data.event || "move_made", {
        ...data,
        game_id: String(gameId),
      });
    }
  }

  res.status(200).json({
    message: "Broadcast enviado com sucesso!"
  });
});

const PORT = process.env.PORT || 3000;

serverStart(httpServer);

httpServer.listen(PORT, () => {
  console.log(`Express + Socket.io server running on port ${PORT}`);
  console.log("Waiting for connections...");
});