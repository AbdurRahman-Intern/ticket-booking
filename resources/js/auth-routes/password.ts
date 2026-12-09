import { make } from './make';
export const request = make('/forgot-password', 'get');
export const email = make('/forgot-password', 'post');
export const update = make('/reset-password', 'post');
