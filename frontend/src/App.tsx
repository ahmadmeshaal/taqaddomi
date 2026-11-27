import { useState } from "react";
import api from "./lib/api";

function App() {
  const [message, setMessage] = useState("");

  async function testConnection() {
    try {
      const response = await api.get("/api/v1/health");
      setMessage(response.data.message);
    } catch (error) {
      console.error(error);
      setMessage("Connection failed");
    }
  }

  return (
    <div>
      <h1>Taqaddomi</h1>

      <button onClick={testConnection}>
        Test API Connection
      </button>

      <p>{message}</p>
    </div>
  );
}

export default App;