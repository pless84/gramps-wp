// End-to-end smoke test against the dev stack (see README.md).
// Run: NODE_PATH=<dir with playwright installed>/node_modules node dev/e2e.mjs [screenshot-dir]
import { chromium } from 'playwright';

const WP = process.env.WP_URL || 'http://localhost:8088';
const GRAMPS = process.env.GRAMPS_URL || 'http://localhost:5077';
const shots = process.argv[2] || '.';
let failures = 0;
const check = (ok, what) => { console.log(`${ok ? 'PASS' : 'FAIL'} ${what}`); if (!ok) failures++; };

const browser = await chromium.launch();
const visitor = await browser.newPage();

// Visitor: living person masked, dead person shown.
await visitor.goto(`${WP}/family-tree/person/I0010/`);
check((await visitor.locator('h1').innerText()) === 'Living Garner', 'visitor sees living person as "Living Garner"');
check((await visitor.locator('.gwp-events').count()) === 0, 'visitor sees no events of living person');
await visitor.goto(`${WP}/family-tree/person/I0044/`);
check((await visitor.locator('h1').innerText()).startsWith('Lewis Anderson'), 'visitor sees dead person by name');
check((await visitor.locator('.gwp-vitals').innerText()).includes('1855-06-21'), 'birth date shown');
await visitor.screenshot({ path: `${shots}/person.png`, fullPage: true });
await visitor.goto(`${WP}/family-tree/tree/I0044/`);
check((await visitor.locator('.gwp-pedigree .gwp-box').count()) >= 7, 'pedigree shows several generations');
await visitor.screenshot({ path: `${shots}/pedigree.png`, fullPage: true });
await visitor.goto(`${WP}/family-tree/search/?gq=Garner`);
check((await visitor.locator('.gwp-result-count').innerText()).includes('found'), 'search shows a result count');

// Admin: login, sees living person in full.
const admin = await browser.newPage();
await admin.goto(`${WP}/wp-login.php`);
await admin.fill('#user_login', 'admin');
await admin.fill('#user_pass', 'admin');
await admin.click('#wp-submit');
await admin.waitForURL(/wp-admin/);
await admin.goto(`${WP}/family-tree/person/I0010/`);
check((await admin.locator('h1').innerText()).startsWith('Howard Lane'), 'admin sees living person in full');

// Settings: connection test.
await admin.goto(`${WP}/wp-admin/admin.php?page=gramps-wp`);
await admin.click('#gwp-test');
await admin.waitForFunction(() => /[✓✗]/.test(document.getElementById('gwp-test-result').textContent));
const result = await admin.locator('#gwp-test-result').innerText();
check(result.startsWith('✓'), `connection test: ${result}`);
await admin.screenshot({ path: `${shots}/settings.png`, fullPage: true });

// Add a person as a child of F0017, then edit them.
await admin.goto(`${WP}/wp-admin/admin.php?page=gramps-wp-person`);
await admin.fill('#gwp-given', 'Testy');
await admin.fill('#gwp-surname', 'McTest');
await admin.selectOption('#gwp-gender', 'F');
await admin.fill('#gwp-birth', '1990-05-01');
await admin.fill('#gwp-family', 'F0017');
await admin.fill('#gwp-note', 'Created by the e2e test.');
await admin.click('#submit');
await admin.waitForLoadState();
const notice = await admin.locator('.notice').first().innerText();
const newId = (notice.match(/Added (I\d+)/) || [])[1];
check(!!newId, `person created: ${notice.trim()}`);

if (newId) {
	await admin.fill('#gwp-given', 'Testina');
	await admin.fill('#gwp-death', '2020');
	await admin.click('#submit');
	await admin.waitForLoadState();
	check((await admin.locator('.notice').first().innerText()).includes('Saved'), 'edit saved');
	await admin.screenshot({ path: `${shots}/editor.png`, fullPage: true });

	// What Gramps Web now has.
	const tok = (await (await fetch(`${GRAMPS}/api/token/`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ username: 'owner', password: 'owner' }) })).json()).access_token;
	const auth = { headers: { Authorization: `Bearer ${tok}` } };
	const [p] = await (await fetch(`${GRAMPS}/api/people/?gramps_id=${newId}&profile=all&extend=note_list`, auth)).json();
	check(p.profile.name_given === 'Testina' && p.profile.name_surname === 'McTest', 'Gramps has the new name');
	check(p.profile.birth.date === '1990-05-01', `Gramps birth date: ${p.profile.birth.date}`);
	check(p.profile.death.date === '2020', `Gramps death date: ${p.profile.death.date}`);
	check(p.profile.primary_parent_family?.gramps_id === 'F0017', 'Gramps links the child to F0017');
	check(p.extended.notes[0]?.text.string === 'Created by the e2e test.', 'Gramps has the note');

	// Visitor sees the change (cache was cleared); dead → name shown.
	await visitor.goto(`${WP}/family-tree/family/F0017/`);
	check((await visitor.locator('.gwp-family').innerText()).includes('Testina McTest'), 'family page lists the new child');

	// Clean up in Gramps.
	for (const ev of p.event_ref_list) await fetch(`${GRAMPS}/api/events/${ev.ref}`, { method: 'DELETE', ...auth });
	for (const n of p.note_list) await fetch(`${GRAMPS}/api/notes/${n}`, { method: 'DELETE', ...auth });
	const del = await fetch(`${GRAMPS}/api/people/${p.handle}`, { method: 'DELETE', ...auth });
	check(del.ok, 'test person removed from Gramps');
}

await browser.close();
console.log(failures ? `${failures} FAILED` : 'ALL PASSED');
process.exit(failures ? 1 : 0);
