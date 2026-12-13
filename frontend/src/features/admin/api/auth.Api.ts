import adminApi from "./adminApi";

import type {
  LoginCredentials,
  LoginResponse,
  VerifyResponse,
  MeResponse,
} from "../types/auth";

let csrfToken = "";

// Get CSRF Token
export async function getCsrfToken() {
  const response = await adminApi.get("/csrf-token");

  csrfToken = response.data.data.csrf_token;

  return csrfToken;
}

// Login with email and password
export async function adminLogin(credentials: LoginCredentials) {
  await getCsrfToken();

  const response = await adminApi.post<LoginResponse>(
    "/auth/login",
    credentials,
    {
      headers: {
        "X-CSRF-TOKEN": csrfToken,
      },
    },
  );

  csrfToken = response.data.data.csrf_token;

  return response.data;
}

// Verify two-factor authentication
export async function verifyTwoFactor(code: string) {
  if (!csrfToken) {
    await getCsrfToken();
  }

  const response = await adminApi.post<VerifyResponse>(
    "/auth/2fa/verify",
    { code },
    {
      headers: {
        "X-CSRF-TOKEN": csrfToken,
      },
    },
  );

  csrfToken = response.data.data.csrf_token;

  return response.data;
}

// Get authenticated admin
export async function getAdmin() {
  const response = await adminApi.get<MeResponse>("/auth/me");

  return response.data;
}
