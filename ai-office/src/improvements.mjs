import { createHash } from 'node:crypto';

// Each candidate must have both an approved product scope and a runnable regression.
const rotation = [
  ['appdev', 'appdev'], ['webdev', 'ui-copy'], ['leo', 'sponsor-review'],
  ['webdev', 'pdf-qa-training'], ['leo', 'pdf-qa-finance'], ['webdev', 'sportler'],
  ['webdev', 'pdf-qa-search'], ['webdev', 'pdf-qa-family'], ['webdev', 'pdf-qa-billing'],
  ['webdev', 'pdf-qa-moderation'], ['webdev', 'pdf-qa-onboarding'], ['webdev', 'sponsor'],
  ['webdev', 'volunteer-offer']
];

export function nextImprovement(runs, eligible, escalation = false) {
  const source = runs.find(r => r.routine && ['completed', 'project-open', 'failed', 'blocked', 'cancelled'].includes(r.status));
  if (!source || !['completed', 'project-open'].includes(source.status)) return;
  const checks = source.projectChecks.filter(c => c.attempt === (source.projectAttempt ?? 0));
  if (!checks.length || checks.some(c => c.status !== 'passed')) return;
  const previous = runs.filter(r => r.improvement);
  if (previous.some(r => (!escalation && r.improvement.origin === source.id) || !['completed','blocked','failed','cancelled'].includes(r.status))) return;
  const approved = rotation.filter(([role, profile]) => eligible(role, profile));
  const fresh = approved.filter(([,profile]) => !previous.some(r => r.verification === profile &&
    Date.now() - Date.parse(r.updatedAt) < 86400000));
  const choices = fresh.length || escalation ? fresh : approved;
  if (!choices.length) return;
  const profiles = previous.map(r => r.verification);
  // Prefer roles that have waited longest, then their least recently examined profile.
  const age = n => n < 0 ? Infinity : n;
  const roleAge = role => age(previous.findIndex(r => r.roleId === role));
  choices.sort(([a,x],[b,y]) => roleAge(b) - roleAge(a) || age(profiles.indexOf(y)) - age(profiles.indexOf(x)));
  const [roleId, profile] = choices[0];
  const suggestion = source.contributions?.find(c => c.role === roleId && c.proposal)?.proposal;
  return { origin: source.id, roleId, profile, suggestion: suggestion?.slice(0, 480) };
}

export function sourceKey(files) {
  return createHash('sha256').update(JSON.stringify(files.map(f => [f.path, f.base]))).digest('hex');
}

// Local, auditable transformations for common patterns. Match the exact input or
// leave it to the developer's general review. No regex replacements across files.
export function localOpportunity(profile, files) {
  const { text, path } = files[0];
  const edits = [];
  function replace(find, replacement) {
    if (text.split(find).length === 2) edits.push({ path, find, replace: replacement });
  }
  if (profile === 'appdev' && !text.includes('formatExpiry(')) {
    const date = 'DateTime.tryParse(offer.expiresAt) == null ? offer.expiresAt : DateFormat.yMd(language.locale.toLanguageTag()).format(DateTime.parse(offer.expiresAt).toLocal())';
    const anchor = '    String text(String key) => teamRoleOfferCopy(language, key);';
    replace(date, 'formatExpiry(offer.expiresAt)');
    replace(anchor, anchor + '\n    String formatExpiry(String value) {\n      final date = DateTime.tryParse(value);\n      if (date == null) return value;\n      return DateFormat.yMd(language.locale.toLanguageTag()).format(date.toLocal());\n    }\n');
    if (edits.length === 2) return { edits, summary: 'Ablaufdatum pro Rollenangebot nur einmal parsen. Ungültige Datumsangaben bleiben sichtbar.' };
  }
  if (profile === 'ui-copy') {
    for (const field of ['email', 'password']) {
      const input = text.match(/<TextInput\b[^>]*>/g)?.find(tag => tag.includes('id="' + field + '"'));
      const error = '<InputError class="mt-2" :message="form.errors.' + field + '" />';
      if (!input || /aria-(invalid|describedby)/.test(input) || text.includes('id="' + field + '-error"')) continue;
      const binding = 'v-model="form.' + field + '"';
      if (!input.includes(binding) || !text.includes(error)) continue;
      replace(binding, binding + '\n                            aria-describedby="' + field + '-error"\n                            :aria-invalid="Boolean(form.errors.' + field + ')"');
      replace(error, error.replace('<InputError ', '<InputError id="' + field + '-error" '));
    }
    if (edits.length === 4) return { edits, summary: 'Fehlermeldungen für E-Mail und Passwort mit den Eingabefeldern verknüpfen und den Fehlerstatus für Screenreader ausgeben.' };
  }
  if (profile === 'sponsor-review') {
    const query = "SponsorPartnership::query()\n                ->where('club_id', $club->id)";
    const projection = "->through(fn (SponsorPartnership $item) => [\n                    'id' => $item->id,\n                    'sponsor' => $item->sponsor?->only('id', 'name'),\n                    'package_code' => $item->package_code,\n                ])";
    const normalized = text.replace(/\r\n/g, '\n');
    if (normalized.includes(projection) && normalized.split(query).length === 2 && !normalized.includes('->select(')) {
      return { summary: 'Für die Anfrageliste nur ID, Sponsorverknüpfung und Paket laden. Vertragsinhalte bleiben in der Detailansicht.',
        edits: [{ path, find: query, replace: query + "\n                ->select(['id', 'sponsor_id', 'package_code'])" }] };
    }
  }
}
