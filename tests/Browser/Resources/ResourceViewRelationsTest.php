<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

beforeEach(function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $this->fixtures = new IntegrationFixtures();
    $this->parent = $this->fixtures->resource(1, 0);
    $this->public = $this->fixtures->collection($GLOBALS['userref'], 'Public relations fixture', public: true);
    $this->featured = $this->fixtures->collection($GLOBALS['userref'], 'Featured relations fixture', extraparams: ['type' => COLLECTION_TYPE_FEATURED]);
    $this->private = $this->fixtures->collection($GLOBALS['userref'], 'Private relations fixture');
    foreach ([$this->public, $this->featured, $this->private] as $collection) {
        add_resource_to_collection($this->parent, $collection);
    }
});

afterEach(function (): void {
    setTestConfiguration('');
    $this->fixtures->cleanUp();
});

it('groups related previews by extension', function (int $width, bool $dark): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures, parent: int} $this */
    setTestConfiguration(<<<'PHP'
        $sort_relations_by_filetype = true;
        $user_pref_appearance = 'device';
        PHP);
    $ref = $this->parent;
    $related = $this->fixtures->resource(1, 0, file_extension: 'jpg');
    expect(update_related_resource($ref, $related))->toBeTrue();
    $page = $this->loginAsAdmin(dark: $dark);
    $page->resize($width, 850)->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->click('#viewoverlay #relations')
        ->assertSeeIn('.resource-related-resources h6', 'jpg')
        ->assertVisible('.resource-related-grid a[data-resource-navigation]');
    expect($page->script(<<<'JS'
        (() => {
            const grid = document.querySelector('.resource-related-grid');
            return grid.scrollWidth <= grid.clientWidth;
        })()
        JS))->toBeTrue();
})->with(['desktop light' => [1366, false], 'phone dark' => [390, true]]);

it('opens related results and collections from the styled Relations tab', function (): void {
    $ref = $this->parent;
    for ($i = 1; $i <= 9; ++$i) {
        $target = $this->fixtures->resource(1, 0);
        update_field($target, $GLOBALS['view_title_field'], "Related title $i");
        expect(update_related_resource($ref, $target))->toBeTrue();
    }
    $page = $this->loginAsAdmin();
    $url = $this->browserUrl("/pages/view.php?ref=$ref&tab=relations");
    $page->resize(1366, 768)->navigate($url)
        ->assertVisible('.resource-related-resources .HelpLink[href*="user/related-resources"]')
        ->assertSeeIn('.resource-related-resources', '9 total')
        ->assertSeeIn('.resource-related-grid li:first-child', 'Related title')
        ->assertSeeIn('.resource-related-collections', 'Public relations fixture')
        ->assertSeeIn('.resource-related-collections', 'Featured relations fixture')
        ->assertDontSeeIn('.resource-related-collections', 'Private relations fixture');
    $page->click('.resource-related-resources .HelpLink')
        ->assertVisible('#modal iframe[src*="/knowledge-base/user/related-resources"]')
        ->click('#modal .backtoresults .closeLink');
    expect($page->script(<<<'JS'
        (() => {
            const grid = document.querySelector('.resource-related-grid');
            const thumbnail = grid.querySelector('img, i').getBoundingClientRect();
            return [grid.children.length, getComputedStyle(grid).gridTemplateColumns.split(' ').length,
                getComputedStyle(grid).gap, thumbnail.width === thumbnail.height,
                getComputedStyle(grid.querySelector('img, i')).objectFit];
        })()
        JS))->toBe([8, 4, '16px', true, 'contain']);
    expect($page->script(<<<'JS'
        ['.resource-related-create', '.resource-related-results'].map(selector => {
            const link = document.querySelector(selector);
            return [link, link.querySelector('i'), link.querySelector('span')]
                .map(element => getComputedStyle(element).textDecorationLine);
        })
        JS))->toBe([['none', 'none', 'underline'], ['none', 'none', 'underline']]);
    $page->click('.resource-related-results > i')
        ->assertPathIs('/pages/search.php')->assertQueryStringHas('search', "!related$ref")
        ->assertPresent("#ResourceShell$target");
    $page->resize(390, 844)->navigate($url)->assertVisible('.resource-related-collections');
    expect($page->script("document.querySelector('.resource-related-grid').scrollWidth <= document.querySelector('.resource-related-grid').clientWidth"))->toBeTrue();
    $page->click(".resource-related-collections a[href$='collection$this->public']")
        ->assertPathIs('/pages/search.php')->assertQueryStringHas('search', "!collection$this->public")
        ->assertPresent("#ResourceShell$ref");
});

it('creates a related record from the empty Relations tab and returns to the parent', function (): void {
    $ref = $this->parent;
    $title = 'New related record ' . generateRandomTestID(8);
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&tab=relations&search=fixture"))
        ->assertVisible('.resource-related-create')->assertNotPresent('.resource-related-grid')
        ->click('.resource-related-create > i')->assertVisible("#modal #mainform[action*='relateto=$ref']")
        ->fill('[name="field_' . $GLOBALS['view_title_field'] . '"]', $title)
        ->click('.QuestionSticky .editsave');
    try {
        $page->assertVisible('.resource-related-grid')->assertNotPresent('#modal #mainform')
            ->assertVisible("#viewoverlay .tab.active[id='relations'][href*='ref=$ref'][href*='search=fixture']")
            ->assertSeeIn('.resource-related-grid', $title);
    } finally {
        $created = get_related_resources($ref);
        foreach ($created as $child) {
            $this->fixtures->trackResource((int) $child);
        }
    }
    expect($created)->toHaveCount(1);
});

it('rechecks a parent locked after opening the creation form', function (): void {
    $ref = $this->parent;
    $page = $this->loginAsAdmin();
    $url = $this->browserUrl("/pages/view.php?ref=$ref&tab=relations");
    $page->navigate($url)->click('.resource-related-create')->assertVisible('#modal #mainform');
    $locker = $this->fixtures->user(generateRandomTestID(12));
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $locker, 'i', $ref]);
    $before = ps_value('SELECT COUNT(*) AS value FROM resource WHERE ref > 0', [], 0);
    expect($page->script(<<<'JS'
        (async () => {
            const form = document.querySelector('#modal #mainform');
            const data = new FormData(form);
            data.set('save', 'true');
            return (await fetch(form.action, {method: 'POST', body: data})).status;
        })()
        JS))->toBe(403);
    expect(get_related_resources($ref))->toBeEmpty()
        ->and(ps_value('SELECT COUNT(*) AS value FROM resource WHERE ref > 0', [], 0))->toBe($before);
    $page->navigate($url)->assertVisible('.resource-related-resources')->assertNotPresent('.resource-related-create');
});

it('honours the parent type settings when opening the editor', function (): void {
    $current = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 1], '');
    $code = '$enable_related_resources = true;';
    setTestConfiguration('$enable_related_resources = false;');
    try {
        expect(save_resource_type(1, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->toBeTrue();
        $page = $this->loginAsAdmin();
        $page->navigate($this->browserUrl("/pages/view.php?ref=$this->parent&tab=relations"))
            ->click('.resource-related-create')->assertVisible('#modal #mainform');
    } finally {
        save_resource_type(1, ['config_options' => $current]);
    }
});

it('shows public collections independently of featured access and existing relationships', function (): void {
    $name = 'viewer' . generateRandomTestID(12);
    $group = $this->fixtures->group(generateRandomTestID(12), 's,g,f*,f-' . $GLOBALS['view_title_field']);
    $user = $this->fixtures->user($name, $group);
    $password = 'RelationsFixture123!';
    ps_query('UPDATE user SET password = ?, approved = 1, last_active = NOW() WHERE ref = ?', [
        's', rs_password_hash('RS' . $name . $password), 'i', $user,
    ]);
    $page = $this->loginAs($name, $password);
    $url = $this->browserUrl("/pages/view/relations.php?ref=$this->parent");
    $page->navigate($url)->assertSeeIn('.resource-related-resources', $GLOBALS['lang']['noresourcesfound'])
        ->assertNotPresent('.resource-related-results')->assertNotPresent('.resource-related-create')
        ->assertSeeIn('.resource-related-collections', 'Public relations fixture')
        ->assertDontSeeIn('.resource-related-collections', 'Featured relations fixture')
        ->assertDontSeeIn('.resource-related-collections', 'Private relations fixture');
    setTestConfiguration('$public_collections_confine_group = true;');
    $page->navigate($url)->assertVisible('.resource-related-resources')->assertNotPresent('.resource-related-collections');
    setTestConfiguration('$show_related_themes = false;');
    $target = $this->fixtures->resource(1, 0);
    update_field($target, $GLOBALS['view_title_field'], 'Hidden title');
    expect(update_related_resource($this->parent, $target))->toBeTrue();
    $page->navigate($url)->assertSeeIn('.resource-related-grid', $GLOBALS['lang']['resourceid'] . ' ' . $target)
        ->assertDontSeeIn('.resource-related-grid', 'Hidden title')->assertNotPresent('.resource-related-collections');
});

it('denies the Relations fragment for an individual external share', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures, parent: int} $this */
    $ref = $this->parent;
    expect(update_related_resource($ref, $this->fixtures->resource(1, 0)))->toBeTrue();
    $key = generate_resource_access_key($ref, $GLOBALS['userref'], 0, '', 'URL');
    $this->fixtures->onCleanup(static fn () => delete_resource_access_key($ref, $key));
    visit($this->browserUrl("/pages/view/relations.php?ref=$ref&k=$key&ajax=true&modal=true"))
        ->assertSee($GLOBALS['lang']['error-permissiondenied'])
        ->assertNotPresent('.resource-related-resources')
        ->assertNotPresent('.resource-related-collections');
});
