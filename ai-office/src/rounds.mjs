import { projectProfiles } from './project-plan.mjs';

const rounds = [
  ['Vereinsaufnahme und Teambeitritt', 'pdf-qa-onboarding', 'sportler'],
  ['Training planen, zu- und absagen, Feedback geben', 'team-population', 'trainer', 'pdf-qa-training'],
  ['Sponsoring anfragen und im Verein entscheiden', 'sponsor', 'sponsor-roles'],
  ['Ehrenamt ausschreiben und Bewerbungen bearbeiten', 'volunteer-offer', 'volunteer-members'],
  ['Mitgliedsbeitrag in Teilbeträgen bezahlen', 'pdf-qa-finance', 'pdf-qa-billing'],
  ['Familienkalender und Meldungen prüfen', 'pdf-qa-family', 'pdf-qa-moderation'],
  ['Anmeldung, Suche und mobile Bedienung', 'pdf-qa-login', 'pdf-qa-search', 'ui-copy', 'ui', 'ux', 'appdev']
];

export function roundPlan(index, people) {
  const [title, ...profiles] = rounds[index % rounds.length];
  const open = new Set(people.flatMap(p => (p.history ?? []).filter(h => h.open)
    .map(h => h.profile)).filter(id => id !== 'webdev' && projectProfiles.some(j => j.id === id)));
  const checks = [...new Set(['webdev', ...open, ...profiles])].map(profile => ({
    profile, purpose: open.has(profile) ? 'Offenen Fehler nachprüfen' : title
  }));
  return { title, number: index + 1, checks };
}
