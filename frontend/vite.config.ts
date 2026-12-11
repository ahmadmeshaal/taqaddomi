import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";
import { fileURLToPath } from "node:url";

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: { alias: { "@": fileURLToPath(new URL("./src", import.meta.url)) } },
  optimizeDeps: { include: ["axios"] },
  server: { proxy: { "/api/v1/admin": { target: "http://localhost:8000" }, "/api/v1/user": { target: "http://localhost:8000" } } },
});
