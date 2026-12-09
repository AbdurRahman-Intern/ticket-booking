import { make } from './make';
export const send = make('/email/verification-notification', 'post');
