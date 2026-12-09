import { make } from './make';
export default { update: make('/settings/profile', 'patch') };
