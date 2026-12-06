export interface Admin {
  id: number;
  full_name: string;
  username: string;
  email: string;
  role: "admin" | "super_admin";
}

export interface LoginCredentials {
  email: string;
  password: string;
}

export interface LoginResponse {
  success: boolean;
  message: string;
  data: {
    authenticated: false;
    two_factor_required: boolean;
    two_factor_setup_required: boolean;
    csrf_token: string;
  };
}

export interface VerifyResponse {
  success: boolean;
  message: string;
  data: {
    authenticated: true;
    admin: Admin;
    csrf_token: string;
  };
}

export interface MeResponse {
  success: boolean;
  data: {
    authenticated: true;
    admin: Admin;
    session?: { authenticated_at: number; expires_at: number; reauthenticated_at: number | null };
  };
}
