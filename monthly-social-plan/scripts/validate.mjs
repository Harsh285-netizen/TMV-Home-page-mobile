// Validates a bundle against schema/schema.json plus business rules.
// Usage: node scripts/validate.mjs [data/bundle.json]
import path from "node:path";
import Ajv from "ajv/dist/2020.js";
import addFormats from "ajv-formats";
import { ROOT, readJSON } from "./lib.mjs";

const file = path.resolve(process.argv[2] || path.join(ROOT, "data", "bundle.json"));
const bundle = readJSON(file);
const schema = readJSON(path.join(ROOT, "schema", "schema.json"));
const ajv = new Ajv({ allErrors: true, strict: false });
addFormats(ajv);
const ok = ajv.validate(schema, bundle);
const problems = ok ? [] : ajv.errors.map((e) => `schema: ${e.instancePath} ${e.message}`);
const warnings = [];

for (const plan of bundle.plans) {
  const client = bundle.clients.find((c) => c.id === plan.clientId);
  if (!client) { problems.push(`plan ${plan.id}: unknown client ${plan.clientId}`); continue; }
  const ids = new Set();
  const pillarNames = new Set(client.pillars.map((p) => p.name));
  for (const post of plan.posts) {
    const where = `${plan.id}/${post.id}`;
    if (ids.has(post.id)) problems.push(`${where}: duplicate post id`);
    ids.add(post.id);
    if (!post.date.startsWith(plan.month)) problems.push(`${where}: date ${post.date} is outside ${plan.month}`);
    if (!pillarNames.has(post.pillar)) problems.push(`${where}: pillar "${post.pillar}" is not one of ${[...pillarNames].join(", ")}`);
    if (post.format === "reel" && !(post.shotList || []).length) problems.push(`${where}: reel without a shot list`);
    if ((post.format === "carousel") && (post.slides || []).length < 2) problems.push(`${where}: carousel needs 2+ slides`);
    if (!["story"].includes(post.format) && !post.caption) problems.push(`${where}: missing caption`);
    if ((post.hashtags || []).length > 5) warnings.push(`${where}: ${post.hashtags.length} hashtags (rule is 3–5)`);
    if (post.format !== "story" && (post.hashtags || []).length < 3) warnings.push(`${where}: fewer than 3 hashtags`);
    if (post.status === "changes" && !(post.changeRequests || []).some((r) => !r.resolved)) warnings.push(`${where}: status 'changes' but no open request`);
  }
  const total = client.pillars.reduce((n, p) => n + p.targetPercent, 0);
  if (Math.round(total) !== 100) warnings.push(`client ${client.id}: pillar targets add up to ${total}%, not 100%`);
}

for (const w of warnings) console.log("warn  " + w);
for (const p of problems) console.log("ERROR " + p);
console.log(problems.length ? `\n${problems.length} problem(s) in ${path.relative(process.cwd(), file)}` : `OK: ${path.relative(process.cwd(), file)} is valid (${warnings.length} warning(s))`);
process.exit(problems.length ? 1 : 0);
