# KeyLion for Next.js

`keylion.ts` lets a Next.js (or any Node 18+) app activate and check a license against your KeyLion store.

## Set up the product

In your store, open KeyLion > Products, edit the product, and under **Software and updates** choose
**Web app or other software**. Updates are not offered for web apps: you deploy them yourself. KeyLion still
issues the key, counts activations per site address and expires or revokes the key.

## Use it

Call it from the server only.

```ts
// app/api/license/route.ts
import { activate, check } from "@/lib/keylion";

const cfg = {
  storeUrl: process.env.KEYLION_STORE_URL!,
  productId: Number(process.env.KEYLION_PRODUCT_ID),
  publicKey: process.env.KEYLION_PUBLIC_KEY!,
  siteUrl: process.env.NEXT_PUBLIC_SITE_URL!,
};

export async function POST(request: Request) {
  const { licenseKey } = await request.json();
  const answer = await activate(cfg, licenseKey);
  if (!answer.success) return Response.json({ ok: false, message: answer.message }, { status: 400 });
  // Save licenseKey and answer.token in your own database or secret store.
  return Response.json({ ok: true, expires: answer.license?.expires });
}
```

Check on a schedule (for example once every 12 hours with a cron job or `unstable_cache`) and keep the last good
answer, so a short outage at the store does not lock your customer out.

## Keep in mind

- No check in code the buyer can read is unbreakable. Run the check on your server, and keep paid features behind it.
- The answers are signed with Ed25519. The file verifies the signature, the request nonce and the signing time.
- The store must be reachable over HTTPS, and the activate, check and deactivate routes must be on (KeyLion > Settings).
