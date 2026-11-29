import { ShieldCheck } from "lucide-react";

function App() {
  return (
    <div className="min-h-screen flex items-center justify-center bg-gray-50">
      <div className="bg-white rounded-2xl shadow-lg p-10 text-center">
        <ShieldCheck className="mx-auto mb-4 text-brand" size={60} />

        <h1 className="text-3xl font-bold text-gray-900">Taqaddomi</h1>

        <p className="mt-2 text-gray-500">Super Admin Portal</p>

        <button className="mt-6 bg-brand text-white font-semibold px-6 py-3 rounded-xl">
          Admin Dashboard
        </button>
      </div>
    </div>
  );
}

export default App;
