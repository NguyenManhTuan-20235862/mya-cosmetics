import 'server-only';
import { connection } from 'next/server';
import { api } from './api';
export { ApiError } from './api';

/** Runtime API_URL belongs to the container, not to the image build environment. */
export async function serverApi<T>(path:string,init:RequestInit={}):Promise<T>{
  await connection();
  return api<T>(path,init);
}
