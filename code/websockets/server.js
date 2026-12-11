import { Server } from "socket.io";
import { handleChatEvents } from "./events/chat.js";
import { handleConnectionEvents } from "./events/connection.js";
import { handleGameEvents } from "./events/game.js";

export const server = {
  io: null,
};

export const serverStart = (httpServer) => {
  server.io = new Server(httpServer, {
    cors: {
      origin: "*",
    },
  });
  server.io.on("connection", (socket) => {
    console.log("New connection:", socket.id);

    handleConnectionEvents(server.io, socket);
    handleChatEvents(server.io, socket);
    handleGameEvents(server.io, socket);
  });
};
