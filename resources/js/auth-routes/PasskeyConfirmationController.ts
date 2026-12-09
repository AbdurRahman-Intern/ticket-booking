import { make } from './make';
export const index = make('/passkeys/confirm/options', 'get');
export const store = make('/passkeys/confirm', 'post');
