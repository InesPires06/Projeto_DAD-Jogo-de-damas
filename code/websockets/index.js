import express from "express";
import http from "http";
import { server, serverStart } from "./server.js";

const app = express();
app.use(express.json());

const httpServer = http.createServer(app);

const TOURNAMENT_EVENTS = new Set([
  "tournament_created",
  "tournament_updated",
  "tournament_started",
  "tournament_ended",
  "tournament_cancelled",
]);

const LOBBY_EVENTS = new Set([
  "game_created",
  "game_started",
  "game_cancelled",
  "game_over",
  ...TOURNAMENT_EVENTS,
]);

app.post("/broadcast-move", (req, res) => {
  const { gameId, tournamentId, ...data } = req.body;
  const eventName = data.event || "move_made";
  const gameIdStr = gameId !== undefined && gameId !== null ? String(gameId) : null;
  const tournamentIdStr =
    tournamentId !== undefined && tournamentId !== null ? String(tournamentId) : null;

  if (server.io) {
    // Utilizador banido
    if (eventName === "user_banned") {
      server.io.emit("user_banned", {
        userId: data.userId,
        reason: data.reason || null,
      });
    }
    // Eventos de torneio
    else if (TOURNAMENT_EVENTS.has(eventName)) {
      server.io.emit("tournament_updated", {
        event: eventName,
        tournament_id: tournamentIdStr,
      });
    }
    // Mantém compatibilidade com separadores antigos na criação de jogo
    else if (eventName === "game_created") {
      server.io.emit("game_created", {
        game_id: gameIdStr,
      });
    }
    // Eventos detalhados continuam apenas na sala da partida
    else if (gameIdStr) {
      server.io.to(`game_${gameIdStr}`).emit(eventName, {
        ...data,
        game_id: gameIdStr,
      });
    }

    // Evento leve para atualizar todos os lobbies sem colidir com GamePage.vue
    if (LOBBY_EVENTS.has(eventName)) {
      server.io.emit("lobby_updated", {
        event: eventName,
        game_id: gameIdStr,
        tournament_id: tournamentIdStr,
      });
    }
  }

  res.status(200).json({
    message: "Broadcast enviado com sucesso!",
  });
});

const PORT = process.env.PORT || 3000;

serverStart(httpServer);

httpServer.listen(PORT, () => {
  console.log(`Express + Socket.io server running on port ${PORT}`);
  console.log("Waiting for connections...");
});