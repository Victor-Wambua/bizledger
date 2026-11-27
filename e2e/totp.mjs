// Minimal RFC 6238 TOTP for the e2e scripts (independent of the PHP implementation).
import crypto from 'node:crypto';
const A = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
export function b32decode(s) {
  let bits = ''; for (const c of s.replace(/=+$/, '').toUpperCase()) bits += A.indexOf(c).toString(2).padStart(5, '0');
  const out = []; for (let i = 0; i + 8 <= bits.length; i += 8) out.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(out);
}
export function code(secret, step) {
  const buf = Buffer.alloc(8); buf.writeBigUInt64BE(BigInt(step));
  const h = crypto.createHmac('sha1', b32decode(secret)).update(buf).digest();
  const o = h[h.length - 1] & 15;
  const n = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(n % 1e6).padStart(6, '0');
}
let last = 0;
/** A code for the newest acceptable step that has not been used yet (the server rejects replays). */
export async function freshCode(secret) {
  for (let tries = 0; tries < 20; tries++) {
    const cur = Math.floor(Date.now() / 30000);
    for (const off of [1, 0, -1]) if (cur + off > last) { last = cur + off; return code(secret, cur + off); }
    await new Promise(r => setTimeout(r, 3000));
  }
  throw new Error('no fresh TOTP step available');
}
