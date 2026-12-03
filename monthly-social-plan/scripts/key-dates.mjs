// Key dates for a month: Indian and global festivals, observances and sale
// moments. Fixed and rule-based dates (e.g. Mother's Day = 2nd Sunday of May)
// are computed exactly. Lunar-calendar festivals move every year: they are
// listed with verify:true and MUST be checked against a current calendar
// (web search or the client) before a post is scheduled on them.
//
// Usage: node scripts/key-dates.mjs --month 2027-01 [--json]
import { args, parseMonthArg, monthLabel, DAYS } from "./lib.mjs";

const pad = (n) => String(n).padStart(2, "0");
const iso = (y, m, d) => `${y}-${pad(m)}-${pad(d)}`;
function nthWeekday(y, m, weekday, n) { // n=1..5, or -1 for last
  if (n > 0) { const first = new Date(y, m - 1, 1).getDay(); return 1 + ((weekday - first + 7) % 7) + (n - 1) * 7; }
  const last = new Date(y, m, 0); return last.getDate() - ((last.getDay() - weekday + 7) % 7);
}

// [month, day, name, tags]
const FIXED = [
  [1, 1, "New Year's Day", "global"], [1, 12, "National Youth Day (Swami Vivekananda Jayanti)", "india"], [1, 13, "Lohri", "india,festival"],
  [1, 26, "Republic Day", "india,sale"], [2, 4, "World Cancer Day", "awareness"],
  [2, 7, "Rose Day (Valentine's week starts)", "global,romance"], [2, 9, "Chocolate Day", "global,romance"], [2, 14, "Valentine's Day", "global,romance,sale"],
  [2, 28, "National Science Day", "india"], [3, 8, "International Women's Day", "global"], [3, 20, "World Sparrow Day", "awareness"],
  [4, 7, "World Health Day", "awareness"], [4, 22, "Earth Day", "global"], [5, 1, "Maharashtra Day / Labour Day", "india,mumbai"],
  [6, 5, "World Environment Day", "global"], [6, 21, "International Yoga Day", "global,india"], [7, 1, "National Doctors' Day (India)", "india"],
  [7, 7, "World Chocolate Day", "global,food"], [8, 15, "Independence Day", "india,sale"], [9, 5, "Teachers' Day (India)", "india"],
  [10, 1, "International Coffee Day", "global,food"], [10, 2, "Gandhi Jayanti", "india"], [10, 10, "World Mental Health Day", "awareness"],
  [10, 16, "World Food Day", "global,food"], [10, 31, "Halloween", "global"], [11, 11, "Singles' Day sales", "global,sale"],
  [11, 14, "Children's Day (India)", "india"], [12, 25, "Christmas", "global,festival"], [12, 31, "New Year's Eve", "global"],
];
// Rule-based: [month, weekday(0=Sun), n, name, tags]
const RULES = [
  [5, 0, 2, "Mother's Day", "global"], [6, 0, 3, "Father's Day", "global"], [8, 0, 1, "Friendship Day (India)", "india"],
  [11, 4, 4, "Thanksgiving (US)", "global"],
];
// Lunar / announced dates. Best-known values; ALWAYS verify before use.
const LUNAR = {
  2026: [["01-14", "Makar Sankranti / Pongal"], ["03-04", "Holi"], ["03-19", "Gudi Padwa / Ugadi"], ["03-20", "Eid al-Fitr"], ["03-26", "Ram Navami"], ["08-28", "Raksha Bandhan"], ["09-04", "Janmashtami"], ["09-14", "Ganesh Chaturthi"], ["10-11", "Navratri begins"], ["10-20", "Dussehra"], ["10-29", "Karva Chauth"], ["11-08", "Diwali"], ["11-10", "Bhai Dooj"], ["11-24", "Guru Nanak Jayanti"]],
  2027: [["01-14", "Makar Sankranti / Pongal"], ["03-10", "Eid al-Fitr"], ["03-22", "Holi"], ["04-07", "Gudi Padwa / Ugadi"], ["04-15", "Ram Navami"], ["08-17", "Raksha Bandhan"], ["08-25", "Janmashtami"], ["09-04", "Ganesh Chaturthi"], ["09-30", "Navratri begins"], ["10-09", "Dussehra"], ["10-18", "Karva Chauth"], ["10-29", "Diwali"], ["10-31", "Bhai Dooj"], ["11-14", "Guru Nanak Jayanti"]],
  2028: [["01-15", "Makar Sankranti / Pongal"], ["02-27", "Eid al-Fitr"], ["03-11", "Holi"], ["10-17", "Diwali"]],
};
// Recurring sale seasons whose exact dates are announced each year.
const SEASONS = {
  1: ["End of Season Sales (winter) run through mid-January", "Republic Day sales usually run in the week before 26 Jan"],
  3: ["IPL season usually starts in late March (verify)"],
  6: ["End of Season Sales (summer) usually start in June"],
  7: ["Amazon Prime Day (India) is usually in July (verify)"],
  8: ["Independence Day sales usually run around 15 Aug"],
  9: ["Festive sales (Amazon Great Indian Festival, Flipkart Big Billion Days) usually start late Sep or early Oct (verify)", "Pitru Paksha: many buyers avoid new purchases in this fortnight (verify dates)"],
  10: ["Festive-season sales continue until Diwali"],
  11: ["Black Friday and Cyber Monday sales", "Wedding season begins after Diwali"],
  12: ["Year-end and Christmas gifting; End of Season Sales begin late December"],
};

export function keyDates(month) {
  const [y, m] = month.split("-").map(Number);
  const out = [];
  for (const [mm, d, name, tags] of FIXED) if (mm === m) out.push({ date: iso(y, m, d), name, tags: tags.split(","), verify: false });
  for (const [mm, wd, n, name, tags] of RULES) if (mm === m) out.push({ date: iso(y, m, nthWeekday(y, m, wd, n)), name, tags: tags.split(","), verify: false });
  if (m === 11) { const tg = nthWeekday(y, 11, 4, 4); out.push({ date: iso(y, 11, tg + 1), name: "Black Friday", tags: ["global", "sale"], verify: false }); const cm = tg + 4; out.push(cm <= 30 ? { date: iso(y, 11, cm), name: "Cyber Monday", tags: ["global", "sale"], verify: false } : { date: iso(y, 12, cm - 30), name: "Cyber Monday", tags: ["global", "sale"], verify: false }); }
  for (const [md, name] of LUNAR[y] || []) if (Number(md.slice(0, 2)) === m) out.push({ date: `${y}-${md}`, name, tags: ["india", "festival"], verify: true });
  if (!LUNAR[y]) out.push({ date: null, name: `No lunar-festival table for ${y}: look up Indian festivals for ${monthLabel(month)}`, tags: ["india"], verify: true });
  out.sort((a, b) => String(a.date).localeCompare(String(b.date)));
  return { month, label: monthLabel(month), dates: out.filter((d) => !d.date || d.date.startsWith(month)), seasons: SEASONS[m] || [] };
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const a = args();
  const month = parseMonthArg(a.month || a._[0]);
  if (!month) { console.error("Usage: node scripts/key-dates.mjs --month 2027-01"); process.exit(1); }
  const res = keyDates(month);
  if (a.json) { console.log(JSON.stringify(res, null, 2)); process.exit(0); }
  console.log(`Key dates for ${res.label}`);
  for (const d of res.dates) {
    const day = d.date ? DAYS[new Date(d.date + "T12:00:00").getDay()] + " " + d.date : "—";
    console.log(`  ${day.padEnd(16)} ${d.name}${d.verify ? "   [VERIFY: lunar or announced date]" : ""}`);
  }
  if (res.seasons.length) { console.log("Seasons:"); res.seasons.forEach((s) => console.log("  - " + s)); }
}
