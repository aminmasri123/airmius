const loginLabels = {
  de: ['Registrieren?', 'Passwort vergessen?', 'Anmelden', 'Angemeldet bleiben'],
  en: ['Register?', 'Forgot password?', 'Log in', 'Remember me'],
  fr: ['Inscription ?', 'Mot de passe oublié ?', 'Connexion', 'Se souvenir de moi'],
  ar: ['إنشاء حساب؟', 'هل نسيت كلمة المرور؟', 'تسجيل الدخول', 'تذكرني']
};

const controls = {
  'register': "form a[href*='/register']",
  'password-reset': "form a[href*='/forgot-password']",
  'sign-in': 'form button[type=submit]',
  'remember-me': 'form label:has(input[name=remember])'
};

export const loginCopyLocales = Object.keys(loginLabels);

export async function loginCopyIssues(page, locale) {
  const issues = [];
  for (const [index, [name, selector]] of Object.entries(controls).entries()) {
    const control = page.locator(selector);
    await control.waitFor({ state: 'visible' });
    const expected = loginLabels[locale][index];
    const observed = (await control.innerText()).trim();
    if (observed !== expected) issues.push({ caseId: `login.${locale}.${name}`, expected: `Anmeldung (${locale.toUpperCase()}) · „${expected}“`,
      observed: `Angezeigt wurde „${observed}“.`, verification: 'ui-copy' });
  }
  return issues;
}

export async function visibleCopyIssues(page) {
  return page.evaluate(() => {
    const locale = document.documentElement.lang.split('-')[0];
    const path = location.pathname.replace(/[^a-z0-9/-]/gi, '-');
    const labels = new Set(Array.from(document.querySelectorAll('a, button, label, h1, h2, h3, [role="alert"]'))
      .filter(element => element.checkVisibility({ visibilityProperty: true, opacityProperty: true }))
      .map(element => element.innerText?.trim()).filter(Boolean));
    const rules = [
      ['encoding', 'Lesbare Oberflächentexte ohne Kodierungsfehler', text => /\uFFFD|Ã[\u0080-\u00BF]|â[\u0080-\u00BF€]/u.test(text)],
      ['arabic-question-mark', 'Arabisches Fragezeichen in arabischen Fragen', text => locale === 'ar' && /\p{Script=Arabic}/u.test(text) && /\?$/.test(text)]
    ];
    return rules.flatMap(([rule, expected, matches]) => {
      const observed = [...labels].find(matches);
      return observed ? [{ caseId: `visible.${locale}.${path}.${rule}`, expected, observed: `Angezeigt wurde „${observed.slice(0, 170)}“.` }] : [];
    });
  });
}

export function copyIssueMessage(issues) {
  return `Airmius-Textprüfung ${JSON.stringify(issues)}`;
}

export function readCopyIssues(message) {
  const line = message?.split('\n').find(row => /^(?:Error: )?Airmius-Textprüfung \[/.test(row));
  if (!line) return [];
  try {
    const issues = JSON.parse(line.slice(line.indexOf('[')));
    return Array.isArray(issues) ? issues.filter(issue => /^login\.(?:de|en|fr|ar)\.[a-z-]+$/.test(issue?.caseId ?? '') &&
      typeof issue.expected === 'string' && typeof issue.observed === 'string' && issue.verification === 'ui-copy') : [];
  } catch { return []; }
}
