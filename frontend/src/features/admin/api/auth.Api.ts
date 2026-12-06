import adminApi, { getCsrfToken } from "./adminApi";
export { getCsrfToken } from "./adminApi";

import type {
  LoginCredentials,
  LoginResponse,
  VerifyResponse,
  MeResponse,
} from "../types/auth";

export async function adminLogin(credentials: LoginCredentials) {
  await getCsrfToken();
  const response = await adminApi.post<LoginResponse>("/auth/login", credentials);
  return response.data;
}

export async function verifyTwoFactor(code: string) {
  await getCsrfToken();
  const response = await adminApi.post<VerifyResponse>("/auth/2fa/verify", { code });
  return response.data;
}

export async function getAdmin() {
  const response = await adminApi.get<MeResponse>("/auth/me");

  return response.data;
}
