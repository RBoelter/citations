/* npx cypress open  --config integrationFolder=plugins/generic/openid/cypress/tests */
describe('Scopus/Crossref Plugin tests', function () {

	it('Disable Scopus/Crossref Plugin', function () {
		cy.login('admin', 'admin', 'publicknowledge');
		// OJS 3.5's top nav is a client-side Vue menu with no stable selector
		// for a fresh page load, so visit the settings page directly instead
		// of clicking through it.
		cy.visit('index.php/publicknowledge/management/settings/website');
		cy.get('button[id="plugins-button"]').click();
		// disable plugin if enabled
		cy.get('input[id^="select-cell-citationsplugin-enabled"]')
			.then($btn => {
				if ($btn.attr('checked') === 'checked') {
					cy.get('input[id^="select-cell-citationsplugin-enabled"]').click();
					// The confirm dialog is a Vue component in 3.5 (no more
					// pkp_modal_panel/pkpModalConfirmButton).
					cy.contains('[data-cy="dialog"] button', 'OK').click();
					cy.get('div:contains(\'The plugin "Scopus/Crossref Plugin" has been disabled.\')');
				}
			});
	});

	it('Enable Scopus/Crossref Plugin', function () {
		cy.login('admin', 'admin', 'publicknowledge');
		cy.visit('index.php/publicknowledge/management/settings/website');
		cy.get('button[id="plugins-button"]').click();
		// Find and enable the plugin
		cy.get('input[id^="select-cell-citationsplugin-enabled"]').click();
		cy.get('div:contains(\'The plugin "Scopus/Crossref Plugin" has been enabled.\')');
	});

	// The settings form and the public endpoint are exercised over HTTP: the
	// legacy plugin grid and its AJAX form are the same on OJS 3.4 and 3.5.
	const settingsUrl = 'index.php/publicknowledge/$$$call$$$/grid/settings/plugins/settings-plugin-grid/manage?category=generic&plugin=citationsplugin&verb=settings';
	const secretKey = 'scopus-key-that-must-not-leak';
	const secretPwd = 'crossref-pwd-that-must-not-leak';

	function decode(html) {
		const textarea = document.createElement('textarea');
		textarea.innerHTML = html;
		return textarea.value;
	}

	function fetchSettingsForm() {
		return cy.request(settingsUrl).then(response => {
			expect(response.body.status).to.eq(true);
			return response.body.content;
		});
	}

	function saveSettings(fields) {
		return fetchSettingsForm().then(form => {
			const action = decode(form.match(/<form[^>]*action="([^"]+)"/)[1]);
			const csrfToken = form.match(/name="csrfToken" value="([^"]+)"/)[1];
			return cy.request({method: 'POST', url: action, form: true, body: Object.assign({csrfToken: csrfToken}, fields)})
				.then(response => expect(response.body.status).to.eq(true));
		});
	}

	const baseSettings = {provider: 'all', crossrefUser: 'someone@example.org', showTotal: '1', showPmc: '1', maxHeight: '300'};

	it('Never sends stored credentials back to the settings form', function () {
		cy.login('admin', 'admin', 'publicknowledge');
		saveSettings(Object.assign({scopusKey: secretKey, crossrefPwd: secretPwd}, baseSettings));

		fetchSettingsForm().then(form => {
			expect(form).not.to.contain(secretKey);
			expect(form).not.to.contain(secretPwd);
			expect(form).to.contain('A Scopus API key is stored.');
			expect(form).to.contain('A Crossref password is stored.');
			expect(form).to.contain('someone@example.org');
			expect(form).not.to.contain('blue border');
			// The form and its field area no longer share an id.
			expect(form.match(/id="citationsSettings"/g)).to.have.length(1);
			// Browsers must not fill the saved OJS login into the empty secret fields.
			expect(form.match(/<input[^>]*autocomplete="new-password"[^>]*>/g)).to.have.length(2);
		});
	});

	it('Keeps a stored credential when its field is left empty, and removes it on request', function () {
		cy.login('admin', 'admin', 'publicknowledge');
		saveSettings(Object.assign({scopusKey: '', crossrefPwd: ''}, baseSettings));
		fetchSettingsForm().then(form => {
			expect(form).to.contain('A Scopus API key is stored.');
			expect(form).to.contain('A Crossref password is stored.');
		});

		saveSettings(Object.assign({scopusKey: '', crossrefPwd: '', clearScopusKey: '1'}, baseSettings));
		fetchSettingsForm().then(form => {
			expect(form).not.to.contain('A Scopus API key is stored.');
			expect(form).to.contain('A Crossref password is stored.');
		});

		saveSettings(Object.assign({scopusKey: '', crossrefPwd: '', clearCrossrefPwd: '1'}, baseSettings));
		fetchSettingsForm().then(form => {
			expect(form).not.to.contain('A Crossref password is stored.');
		});
	});

	// PKP's test data has no published article with a DOI, so the plugin's real
	// template, style and script are rendered into a page, and the citations
	// address answers with a fixed result.
	function renderCitations(content) {
		const base = Cypress.config('baseUrl').replace(/\/$/, '') + '/plugins/generic/citations/';
		cy.intercept('GET', '**/citations-stub', {body: {status: true, content: content}}).as('citations');
		cy.visit('index.php/publicknowledge');
		cy.readFile('plugins/generic/citations/templates/citations.tpl').then(template => {
			const html = template
				.replace(/\{\*[\s\S]*?\*\}/g, '')
				.replace(/\{if [\s\S]*?\{\/if\}/g, '')
				.replace(/\{url [^}]*\}/g, '/citations-stub')
				.replace(/\{\$citationsImagePath[^}]*\}/g, base + 'images/')
				.replace(/\{\$citationsDoi[^}]*\}/g, '10.1234%2Fexample');
			cy.document().then(doc => {
				doc.body.innerHTML = '<link rel="stylesheet" href="' + base + 'css/citations.css">' + html;
				const script = doc.createElement('script');
				script.src = base + 'js/citations.js';
				doc.body.appendChild(script);
			});
		});
		cy.wait('@citations');
	}

	it('Shows the Europe PMC and Google Scholar links without numbers when totals are off', function () {
		// What the server sends with "Enable total number of citations" unticked.
		renderCitations({crossref: {citations: []}, scopus: {citations: []}, europepmc: [], google: true});

		cy.get('.citations-count-europepmc').should('be.visible');
		cy.get('.citations-count-europepmc .badge_total').should('have.text', '');
		cy.get('.citations-count-google').should('be.visible');
		cy.get('.citations-count-crossref').should('not.be.visible');
		cy.get('.citations-count-scopus').should('not.be.visible');
	});

	it('Shows the numbers when totals are on', function () {
		renderCitations({crossref: {count: 2, citations: []}, europepmc: {count: 5}});

		cy.get('.citations-count-crossref').should('be.visible').find('.badge_total').should('have.text', '2');
		cy.get('.citations-count-europepmc').should('be.visible').find('.badge_total').should('have.text', '5');
		cy.get('.citations-count-scopus').should('not.be.visible');
		cy.get('.citations-count-google').should('not.be.visible');
	});

	it('Serves citations only for the journal\'s own published articles', function () {
		const endpoint = 'index.php/publicknowledge/citations/get';
		const rejected = {
			// The old endpoint queried any DOI with the journal's credentials.
			[endpoint + '?doi=10.1371/journal.pmed.0020124']: 'Missing submission',
			[endpoint + '/not-a-number']: 'Missing submission',
			[endpoint + '/999999']: 'Unknown submission',
			// Submission 2 of the test data is not published.
			[endpoint + '/2']: 'Unknown submission',
			// Submission 1 is published, but has no DOI.
			[endpoint + '/1']: 'Missing DOI',
		};
		Object.keys(rejected).forEach(url => {
			cy.request(url).then(response => {
				expect(response.status).to.eq(200);
				expect(response.body.status, url).to.eq(false);
				expect(response.body.content, url).to.eq(rejected[url]);
			});
		});
	});
});
