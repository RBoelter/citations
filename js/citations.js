(function () {
    const pluginContainer = document.querySelector('#citation-plugin');
    if (!pluginContainer) {
        return;
    }
    const loader = pluginContainer.querySelector('#citations-loader');
    const providerList = ['crossref', 'scopus', 'europepmc', 'google'];
    const listSources = ['crossref', 'scopus'];
    const doiPattern = /^10\.\d{4,9}\/\S+$/;

    // Everything below comes from third-party metadata (titles, authors,
    // DOIs deposited at Crossref or Scopus), so it is only ever written as
    // text, never as HTML.
    fetchCitationsData(pluginContainer.getAttribute('data-citations-url'));

    function fetchCitationsData(url) {
        if (!url) {
            return;
        }
        fetch(url, {method: 'GET', credentials: 'same-origin'})
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Error getting API Data!');
                }
                return response.json();
            })
            .then(function (data) {
                if (data && data.status && data.content && typeof data.content === 'object') {
                    displayTotalContent(data.content);
                    displayListContent(data.content);
                }
            })
            .catch(function (error) {
                console.log(error);
            })
            .finally(function () {
                if (loader) {
                    loader.style.display = 'none';
                }
            });
    }

    function displayTotalContent(data) {
        let gridColumns = '';
        providerList.forEach(function (provider) {
            if (!Object.prototype.hasOwnProperty.call(data, provider)) {
                return;
            }
            const entry = data[provider];
            const hasCount = Boolean(entry) && Number.isInteger(entry.count);
            // Google Scholar and Europe PMC link to a search, which helps
            // without a number too ("Enable total number of citations"
            // unticked); Crossref and Scopus show nothing but their number.
            const isLink = 'google' === provider || 'europepmc' === provider;
            if (!hasCount && !(isLink && entry)) {
                return;
            }
            const box = pluginContainer.querySelector('.citations-count-' + provider);
            if (hasCount) {
                box.querySelector('.badge_total').textContent = String(entry.count);
            }
            box.style.display = 'block';
            gridColumns += '1fr ';
        });
        gridColumns = gridColumns.trim();
        pluginContainer.querySelector('.citations-count').style.gridTemplateColumns = gridColumns;
        if (gridColumns.length === 3) {
            pluginContainer.querySelector('.citations-count').querySelector('img').style.maxWidth = '50%';
        }
    }

    function displayListContent(data) {
        const list = pluginContainer.querySelector('.citations-list');
        providerList.forEach(function (provider) {
            const entry = data[provider];
            if (entry && Array.isArray(entry.citations)) {
                entry.citations.forEach(function (item) {
                    if (item && typeof item === 'object') {
                        list.append(createListElement(item));
                    }
                });
            }
        });
    }

    function text(value) {
        return (typeof value === 'string' || typeof value === 'number') ? String(value) : '';
    }

    function createListElement(item) {
        const prototype = pluginContainer.querySelector('.cite-prototype').cloneNode(true);
        prototype.classList.remove('cite-prototype');
        prototype.style.display = 'block';

        const source = text(item.source).toLowerCase();
        const image = prototype.querySelector('.cite-img');
        if (listSources.includes(source)) {
            image.src = pluginContainer.getAttribute('data-img-url') + source + '.png';
            image.alt = source.charAt(0).toUpperCase() + source.slice(1) + ' Logo';
        } else {
            image.remove();
        }

        prototype.querySelector('.cite-author').textContent = text(item.authors);
        if (text(item.year) !== '') {
            prototype.querySelector('.cite-date').textContent = '(' + text(item.year) + ')';
        }
        if (text(item.title) !== '') {
            const title = document.createElement('strong');
            title.textContent = text(item.title) + '.';
            prototype.querySelector('.cite-title').append(title);
        }

        let info = text(item.journal);
        if (text(item.volume) !== '') {
            info += ', ' + text(item.volume);
        }
        if (text(item.issue) !== '') {
            info += '(' + text(item.issue) + ')';
        }
        if (text(item.pages) !== '') {
            info += ', ' + text(item.pages);
        }
        prototype.querySelector('.cite-info').textContent = info + '.';

        const doi = text(item.doi).trim();
        if (doiPattern.test(doi)) {
            const link = document.createElement('a');
            link.href = 'https://doi.org/' + doi.split('/').map(encodeURIComponent).join('/');
            link.target = '_blank';
            link.rel = 'noreferrer';
            link.textContent = doi;
            prototype.querySelector('.cite-doi').append(link);
        }

        return prototype;
    }
})();
