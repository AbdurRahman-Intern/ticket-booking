import { make } from './make';
export const enable = make('/user/two-factor-authentication', 'post');
export const disable = make('/user/two-factor-authentication', 'delete');
export const confirm = make(
    '/user/confirmed-two-factor-authentication',
    'post',
);
export const qrCode = make('/user/two-factor-qr-code', 'get');
export const secretKey = make('/user/two-factor-secret-key', 'get');
export const recoveryCodes = make('/user/two-factor-recovery-codes', 'get');
export const regenerateRecoveryCodes = make(
    '/user/two-factor-recovery-codes',
    'post',
);
