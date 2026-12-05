import axios from "axios";

const adminApi = axios.create({
  baseURL: import.meta.env.VITE_ADMIN_API_URL,

  withCredentials: true,

  withXSRFToken: false,

  headers: {
    Accept: "application/json",
    "Content-Type": "application/json",
  },
});

export default adminApi;
