import { useState } from "react";
import { Button } from "@/components/ui/button";
import { getCsrfToken } from "@/features/admin/api/authApi";

function App() {
  const [message, setMessage] = useState("Not connected");

  async function testConnection() {
    try {
      setMessage("Connecting...");

      await getCsrfToken();

      setMessage("Connected successfully");
    } catch (error) {
      console.error(error);

      setMessage("Connection failed");
    }
  }

  return (
    <div className="min-h-screen flex flex-col items-center justify-center gap-4">
      <h1 className="text-3xl font-bold">Taqaddomi Admin</h1>

      <p>{message}</p>

      <Button onClick={testConnection}>Test API Connection</Button>
    </div>
  );
}

export default App;
