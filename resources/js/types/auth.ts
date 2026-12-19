/** A logged-in user as shared by Laravel. */
export type User = {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
};

/** Login info shared on every page: the user, their permissions and their agency (if any). */
export type Auth = {
    user: User;
    isSuperAdmin: boolean;
    permissions: string[];
    agency: { name: string; code: string; logo_path: string | null } | null;
};

/** A saved passkey (a login credential stored on the user's device). Dates arrive pre-formatted. */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

/** Data for setting up two-factor authentication: a QR code image (SVG text) and its URL. */
export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

/** The text key a user can type by hand instead of scanning the QR code. */
export type TwoFactorSecretKey = {
    secretKey: string;
};
