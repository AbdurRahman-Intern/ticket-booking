import { make } from './make';
export const home = make('/', 'get');
export const login = make('/login', 'get');
export const logout = make('/logout', 'post');
export const dashboard = make('/dashboard', 'get');
