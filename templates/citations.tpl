<div id="citation-plugin" class="item citations-container" data-citations-url="{url page="citations" op="get" path=$citationsSubmissionId}" data-img-url="{$citationsImagePath|escape}">
    <div id="citations-loader"></div>
    <div class="citations-count">
        <div class="citations-count-crossref">
            <img class="img-fluid" src="{$citationsImagePath|escape}crossref.png" alt="Crossref"/>
            <div class="badge_total"></div>
        </div>
        <div class="citations-count-scopus">
            <img src="{$citationsImagePath|escape}scopus.png" alt="Scopus"/>
            <br/>
            <span class="badge_total"></span>
        </div>
        <div class="citations-count-google">
            <a href="https://scholar.google.com/scholar?q={$citationsDoi|escape:'url'}" target="_blank" rel="noreferrer">
                <img src="{$citationsImagePath|escape}scholar.png" alt="Google Scholar"/>
            </a>
        </div>
        <div class="citations-count-europepmc">
            {* Same REF-scoped query the badge count comes from, so the linked
               result list matches the number shown next to it. *}
            <a href="https://europepmc.org/search?query=REF%3A%22{$citationsDoi|escape:'url'}%22" target="_blank" rel="noreferrer">
                <img src="{$citationsImagePath|escape}pmc.png" alt="Europe PMC"/>
                <br/>
                <span class="badge_total"></span>
            </a>
        </div>
    </div>
    <div class="citations-list">
        <div class="cite-itm cite-prototype" style="display: none">
            <img class="cite-img img-fluid" src="" alt="">
            <div>
                <span class="cite-author"></span>
                <span class="cite-date"></span>
            </div>
            <div>
                <span class="cite-title"></span>
                <span class="cite-info"></span>
            </div>
            <div class="cite-doi"></div>
        </div>
    </div>
    {if $citationsMaxHeight > 0}
        <style>
            .citations-container {
                overflow-y: auto;
                overflow-x: hidden;
                max-height: {$citationsMaxHeight}px;
            }
        </style>
    {/if}
</div>
