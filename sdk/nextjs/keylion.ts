/**
 * KeyLion client for Next.js (and any Node 18+ server).
 *
 * Copy this one file into your project (for example lib/keylion.ts) and call it from the SERVER only:
 * a route handler, a server action, middleware that runs on Node, or a build script.
 * Never call it from browser code: that would put the license key and your logic in the buyer's hands.
 *
 * Every answer from your store is signed. This file checks the signature, the request nonce and the
 * signing time before it trusts anything, exactly like the WordPress SDK does.
 */
import { createPublicKey, randomBytes, verify } from "node:crypto";

export type KeyLionConfig = {
  /** The store that runs KeyLion, for example https://example.com */
  storeUrl: string;
  /** Product or tier ID in that store. */
  productId: number;
  /** Base64 public key from KeyLion > Settings. */
  publicKey: string;
  /** The address of the site that is using the license, for example https://customer.example.com */
  siteUrl: string;
  /** Your app's version. Optional. */
  version?: string;
};

export type KeyLionAnswer = {
  success: boolean;
  code?: string;
  message?: string;
  token?: string;
  license?: { status?: string; expires?: string };
  [key: string]: unknown;
};

const SIGNATURE_WINDOW_SECONDS = 600;
// Wraps a raw 32-byte Ed25519 public key so Node can read it.
const ED25519_SPKI_PREFIX = Buffer.from("302a300506032b6570032100", "hex");

function publicKeyObject(base64Key: string) {
  const raw = Buffer.from(base64Key, "base64");
  if (raw.length !== 32) throw new Error("The KeyLion public key is not valid.");
  return createPublicKey({ key: Buffer.concat([ED25519_SPKI_PREFIX, raw]), format: "der", type: "spki" });
}

async function call(
  cfg: KeyLionConfig,
  route: "activate" | "deactivate" | "check" | "version",
  params: Record<string, string>
): Promise<KeyLionAnswer> {
  const nonce = randomBytes(12).toString("hex");
  const body = new URLSearchParams({
    site_url: cfg.siteUrl,
    product_id: String(cfg.productId),
    version: cfg.version ?? "0",
    nonce,
    ...params,
  });

  const response = await fetch(`${cfg.storeUrl.replace(/\/+$/, "")}/wp-json/keylion/v1/${route}`, {
    method: "POST",
    body,
    cache: "no-store",
  });
  const raw = (await response.json().catch(() => null)) as { payload?: string; signature?: string; message?: string } | null;

  if (!raw || !raw.payload || !raw.signature) {
    // The store refused before it could sign (route off, HTTPS required, rate limited).
    throw new Error(raw?.message ?? `The license server sent an answer that could not be verified (HTTP ${response.status}).`);
  }
  const valid = verify(null, Buffer.from(raw.payload), publicKeyObject(cfg.publicKey), Buffer.from(raw.signature, "base64"));
  if (!valid) throw new Error("The license server answer failed its signature check.");

  const data = JSON.parse(raw.payload) as KeyLionAnswer & { nonce?: string; signed_at?: number };
  if (data.nonce !== nonce) throw new Error("The license server answer did not match this request.");
  if (!data.signed_at || Math.abs(Date.now() / 1000 - Number(data.signed_at)) > SIGNATURE_WINDOW_SECONDS) {
    throw new Error("The license server answer is out of date. Check this server's clock.");
  }
  return data;
}

/** Activate a key for this site. Save the returned `token`: it is needed for check() and deactivate(). */
export const activate = (cfg: KeyLionConfig, licenseKey: string, label = cfg.siteUrl) =>
  call(cfg, "activate", { license_key: licenseKey, label });

/** Ask whether the key is still valid for this site. Cache the answer (about 12 hours) instead of calling on every request. */
export const check = (cfg: KeyLionConfig, licenseKey: string, token: string) =>
  call(cfg, "check", { license_key: licenseKey, token });

/** Free this site's activation. */
export const deactivate = (cfg: KeyLionConfig, licenseKey: string, token: string) =>
  call(cfg, "deactivate", { license_key: licenseKey, token });
