export type User = {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
};

export type Auth = {
    user: User;
    isSuperAdmin: boolean;
    permissions: string[];
    agency: { name: string; code: string; logo_path: string | null } | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
