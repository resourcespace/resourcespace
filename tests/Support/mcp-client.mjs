import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {Client} from '@modelcontextprotocol/sdk/client/index.js';
import {StreamableHTTPClientTransport} from '@modelcontextprotocol/sdk/client/streamableHttp.js';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const fixture = JSON.parse(input);
const server = new URL('/api/mcp/', fixture.server);
let login, verifier, tokens;
let registration = fixture.discovery ? undefined : {client_id: 'pest-client'};
const provider = {
    clientMetadataUrl: fixture.discovery ? 'https://chatgpt.com/oauth/client.json' : undefined,
    saveClientInformation: value => { registration = value; },
    redirectUrl: fixture.callback,
    clientMetadata: {redirect_uris: [fixture.callback], scope: 'resources.read', token_endpoint_auth_method: 'none'},
    clientInformation: () => registration,
    state: () => 'test-state',
    tokens: () => tokens,
    saveTokens: value => { tokens = value; },
    codeVerifier: () => verifier,
    saveCodeVerifier: value => { verifier = value; },
    redirectToAuthorization: url => { login = url; },
};
const transport = new StreamableHTTPClientTransport(server, {authProvider: provider});
const client = new Client({name: 'ResourceSpace integration test', version: '1'});
await client.connect(transport);
const expected = ['download_resource', 'search_resources', 'get_resource', 'get_resource_preview', 'get_resource_types',
    'get_resource_type_fields', 'get_field_options', 'get_related_resources', 'search_collections', 'get_collection_resources',
    'get_featured_collections', 'get_resource_usage', 'get_resource_log', 'get_resource_comments', 'get_system_info',
    'get_resource_counts', 'get_field_statistics', 'get_field_value_counts', 'get_download_statistics', 'find_duplicate_resources',
    'get_resources', 'get_current_user', 'search_users', 'get_user_statistics', 'get_user_groups', 'get_workflow_states',
    'get_resource_requests', 'list_reports', 'get_activity_statistics', 'get_storage_statistics', 'get_licences', 'get_consent',
    'get_external_shares', 'get_resource_annotations', 'audit_resources', 'get_processing_jobs', 'get_collection_searches', 'get_brand_guidelines', 'get_notifications', 'get_workflow_transitions', 'get_search_statistics', 'get_plugin_fields', 'get_metadata_completeness', 'find_similar_resources', 'get_resource_representations', 'get_collection_history'].sort();
const catalogue = await client.listTools();
assert.deepEqual(catalogue.tools.map(tool => tool.name).sort(), expected);
for (const tool of catalogue.tools) {
    assert.deepEqual(tool._meta.securitySchemes, [{type: 'oauth2', scopes: ['resources.read']}]);
}
assert.equal(login, undefined);
await assert.rejects(client.callTool({name: 'search_resources', arguments: {query: fixture.name}}));
assert.ok(login, 'The SDK must discover the authorisation endpoint');
assert.equal(login.pathname, '/api/mcp/authorise.php');
assert.equal(login.searchParams.get('client_id'), fixture.discovery ? provider.clientMetadataUrl : 'pest-client');
const headers = Object.fromEntries(fixture.headers.map(line => {
    const colon = line.indexOf(':');
    return [line.slice(0, colon), line.slice(colon + 1).trim()];
}));
const signIn = await fetch(login, {redirect: 'manual', headers: {'User-Agent': headers['User-Agent'],
    Cookie: headers.Cookie.replace(/^user=[^;]+; /, '')}});
assert.ok([302, 303].includes(signIn.status) && signIn.headers.get('location').includes('/login.php'));
const consent = await fetch(login, {headers, redirect: 'manual'});
assert.equal(consent.status, 200, 'Browser consent page');
const html = await consent.text();
if (fixture.discovery) {
    assert.ok(html.includes('Client identity: ' + provider.clientMetadataUrl));
    assert.ok(html.includes('Return to: ' + new URL(fixture.callback).hostname));
}
const field = html.match(/<form method="post">\s*<input type="hidden" name="([^"]+)" value="([^"]+)"/);
assert.ok(field, 'Consent page must supply a form token');
const decide = (decision, csrf) => fetch(login, {
    method: 'POST', headers, redirect: 'manual', body: new URLSearchParams({decision, [field[1]]: csrf}),
});
assert.equal((await decide('allow', '')).status, 400);
const rejected = new URL((await decide('deny', field[2])).headers.get('location'));
assert.equal(rejected.searchParams.get('iss'), fixture.server);
assert.equal(rejected.searchParams.get('error'), 'access_denied');
const approved = await decide('allow', field[2]);
assert.equal(approved.status, 303);
const destination = new URL(approved.headers.get('location'));
assert.equal(destination.searchParams.get('iss'), fixture.server);
assert.equal(destination.searchParams.get('state'), 'test-state');
await transport.finishAuth(destination.searchParams.get('code'));
await client.close();
const session = new Client({name: 'ResourceSpace integration test', version: '1'});
await session.connect(new StreamableHTTPClientTransport(server, {authProvider: provider}));
try {
    assert.deepEqual(session.getServerVersion().icons, [{src: fixture.server + '/gfx/titles/logo.png'}]);
    const {tools} = await session.listTools();
    assert.deepEqual(tools.map(tool => tool.name).sort(), expected);
    const call = (name, args) => session.callTool({name, arguments: args});
    if (fixture.reviewer) {
        const result = await call('get_resource', {ref: fixture.ref});
        assert.ok(!result.isError && !('created_by' in result.structuredContent));
        assert.equal(result.structuredContent.creation_date, fixture.timestamp);
        const searchThumb = await call('search_resources', {query: String(fixture.ref)});
        const markedThumb = searchThumb.content.find(item => item.type === 'image');
        assert.equal(createHash('sha256').update(Buffer.from(markedThumb.data, 'base64')).digest('hex'), fixture.screenDigest);
        const directThumb = await call('get_resource_preview', {ref: fixture.ref, size: 'thumbnail'});
        assert.equal(directThumb.content.find(item => item.type === 'image').data, markedThumb.data);
        const history = await call('get_resource_log', {ref: fixture.ref, limit: 100});
        assert.ok(history.structuredContent.events.length > 0);
        assert.ok(history.structuredContent.total >= history.structuredContent.events.length);
        assert.ok(history.structuredContent.events.every(row => row.field !== fixture.hidden && !('access_key' in row)));
        assert.ok((await call('get_field_statistics', {field: fixture.hidden})).isError);
        assert.ok((await call('get_resource_type_fields', {resource_type: fixture.custom})).isError);
        await session.close();
        process.exit(0);
    }
    const {resources: templates} = await session.listResources();
    const uri = tools.find(tool => tool.name === 'search_resources')._meta.ui.resourceUri;
    assert.ok(templates.some(template => template.uri === uri));
    assert.match((await session.readResource({uri})).contents[0].text, /ui\/initialize/);
    const schema = await call('search_resources', {mode: 'schema', resource_type: 1, limit: 100});
    assert.ok(schema.structuredContent.fields.some(field => field.ref === fixture.category && field.options_available));
    assert.ok(!schema.structuredContent.fields.some(field => field.ref === fixture.hidden));
    assert.ok((await call('search_resources', {mode: 'schema', resource_type: 1, field: fixture.hidden})).isError);
    const options = await call('search_resources', {mode: 'schema', resource_type: 1, field: fixture.category});
    assert.ok(options.structuredContent.options.some(option => Number(option.ref) === fixture.option));
    const search = async args => (await call('search_resources', {query: fixture.name, ...args})).structuredContent;
    for (const args of [
        {resource_type: 1}, {orientation: 'landscape'}, {field: fixture.category, option: fixture.option, resource_type: 1},
        {date_from: '2025-09-01', date_to: '2025-09-01'}
    ]) {
        const filtered = await search(args);
        assert.deepEqual(filtered.resources?.map(row => Number(row.ref)), [fixture.ref], JSON.stringify({args, filtered}));
    }
    assert.equal((await search({date_from: '2025-09-02'})).total, 0);
    const ordered = await search({order_by: 'resourceid', sort: 'asc', workflow_state: 0});
    assert.deepEqual(ordered.resources.map(item => item.ref), [fixture.ref, fixture.blocked]);
    assert.equal((await call('search_resources', {resource_type: 1, field: fixture.field, option: fixture.option})).isError, true);
    assert.equal((await call('search_resources', {metadata_fields: ['bad']})).structuredContent.error.code, 'invalid_arguments');
    assert.equal((await search({limit: 1, offset: 1})).total, 2);
    assert.ok((await call('search_resources', {date_from: '2025-02-30'})).isError);
    const result = await call('search_resources', {query: fixture.name, metadata_fields: [fixture.field, fixture.hidden]});
    const row = result.structuredContent.resources.find(row => Number(row.ref) === fixture.ref);
    assert.equal(row.title, fixture.name);
    assert.deepEqual(row.metadata.map(value => value.field), [fixture.field]);
    assert.deepEqual(row.rights.map(value => value.field), [fixture.field]);
    assert.equal(row.metadata[0].value, fixture.name);
    assert.equal(row.thumbnail_fields[0].value, fixture.name);
    assert.equal(row.rights[0].value, fixture.name);
    assert.equal(row.orientation, 'landscape');
    assert.equal(row.workflow_state, 0);
    assert.equal(row.duration, fixture.name);
    assert.equal(row.access, 0);
    assert.equal(row.url, fixture.server + '/pages/view.php?ref=' + fixture.ref);
    assert.ok(row.resource_type_name);
    assert.equal((await fetch(row.preview_url)).status, 401);
    const preview = await call('get_resource', {ref: fixture.ref, preview: 'screen'});
    const screenBytes = Buffer.from(preview.content.find(part => part.type === 'image').data, 'base64');
    assert.equal(createHash('sha256').update(screenBytes).digest('hex'), fixture.screenDigest);
    const screenResponse = await fetch(row.preview_url, {headers: {Authorization: 'Bearer ' + tokens.access_token}});
    assert.equal(screenResponse.status, 200);
    assert.deepEqual(Buffer.from(await screenResponse.arrayBuffer()), screenBytes);
    const cleanOnly = await call('get_resource', {ref: fixture.blocked, preview: 'screen'});
    assert.ok(!cleanOnly.isError && !cleanOnly.content.some(part => part.type === 'image'));
    const noScreen = await call('get_resource_preview', {ref: fixture.blocked});
    assert.equal(noScreen.structuredContent.error.code, 'preview_unavailable');
    const cleanOnlyUrl = new URL(row.preview_url);
    cleanOnlyUrl.searchParams.set('ref', fixture.blocked);
    assert.equal((await fetch(cleanOnlyUrl, {headers: {Authorization: 'Bearer ' + tokens.access_token}})).status, 404);
    assert.ok((await call('get_resource_preview', {ref: fixture.restricted, size: 'thumbnail', page: 2})).isError);
    const deniedPreview = await call('get_resource', {ref: fixture.restricted, preview: 'screen'});
    assert.ok(!deniedPreview.content.some(part => part.type === 'image'));
    assert.ok(result.structuredContent.resources.some(row => Number(row.ref) === fixture.ref));
    assert.ok(result.structuredContent.resources.some(row => Number(row.ref) === fixture.blocked));
    const images = result.content.filter(item => item.type === 'image');
    assert.equal(images.length, 1);
    assert.equal(images[0].mimeType, 'image/jpeg');
    assert.equal(result.content[result.content.indexOf(images[0]) - 1].text, 'Thumbnail for resource ' + fixture.ref);
    assert.equal(createHash('sha256').update(Buffer.from(images[0].data, 'base64')).digest('hex'), fixture.thumbDigest);
    const restricted = await call('search_resources', {query: 'watermark' + fixture.id});
    assert.ok(restricted.structuredContent.resources.some(row => Number(row.ref) === fixture.restricted));
    assert.ok(!restricted.content.some(item => item.type === 'image'));
    const {structuredContent: resource} = await call('get_resource', {ref: fixture.ref});
    assert.equal(resource.created_by, fixture.display);
    assert.deepEqual(resource.location, {latitude: 51.5, longitude: -1.2});
    assert.equal(resource.creation_date, fixture.timestamp);
    const read = async (name, args = {}) => {
        const response = await call(name, args);
        assert.ok(!response.isError, name + ': ' + response.content[0].text);
        return response.structuredContent;
    };
    assert.deepEqual((await search({date_basis: 'created', date_from: '2024-06-08', date_to: '2024-06-08'})).resources.map(r => r.ref), [fixture.ref]);
    assert.equal((await call('get_resource_preview', {ref: fixture.ref, page: 2501})).structuredContent.error.code, 'invalid_arguments');
    assert.equal((await call('get_resource_preview', {ref: fixture.ref, size: 'large', page: 2})).structuredContent.error.code, 'preview_unavailable');
    const audit = await read('audit_resources', {query: fixture.name, date_basis: 'created', date_from: '2024-06-08', date_to: '2024-06-08'});
    assert.deepEqual(audit.rows.map(item => Number(item.ref)), [fixture.ref]);
    assert.ok((await call('audit_resources', {missing_fields: [fixture.hidden]})).isError);
    assert.ok(!(await read('search_collections', {ref: fixture.ref})).collections.some(item => item.ref === fixture.unshared));
    assert.ok((await call('get_collection_searches', {collection: fixture.unshared})).isError);
    assert.ok(Array.isArray((await read('get_plugin_fields', {resource_type: 1})).rows));
    assert.ok(Array.isArray((await read('get_notifications')).rows));
    assert.equal((await read('get_metadata_completeness', {query: fixture.name, metadata_fields: [fixture.field]})).rows[0].field, fixture.field);
    assert.equal((await call('get_search_statistics', {date_from: '2025-01-01', date_to: '2025-01-31'})).structuredContent.error.code, 'permission_denied');
    const representations = (await read('get_resource_representations', {ref: fixture.ref})).rows;
    assert.deepEqual(representations.map(r => r.size), ['thumbnail', 'screen']);
    assert.equal((await fetch(representations[1].url)).status, 401);
    assert.deepEqual(Buffer.from(await (await fetch(representations[1].url, {headers: {Authorization: 'Bearer ' + tokens.access_token}})).arrayBuffer()), screenBytes);
    assert.ok((await call('get_collection_history', {collection: fixture.unshared})).isError);
    assert.ok((await read('get_current_user')).permissions.includes('s'));
    assert.ok((await read('get_workflow_states')).rows.every(state => state.id !== 3));
    assert.ok((await call('get_resources', {refs: Array(11).fill(fixture.ref)})).isError);
    const batch = await read('get_resources', {refs: [fixture.ref, fixture.private], metadata_fields: [fixture.field, fixture.hidden]});
    assert.deepEqual(batch.resources[0].metadata.map(item => item.field), [fixture.field]);
    assert.equal(batch.resources[1].status, 'unavailable');
    for (const tool of ['search_users', 'get_user_statistics', 'get_user_groups', 'get_resource_requests', 'list_reports', 'get_storage_statistics']) {
        assert.equal((await call(tool, {})).structuredContent.error.code, 'permission_denied');
    }
    assert.equal((await call('get_activity_statistics', {date_from: '2025-01-01', date_to: '2025-12-31'})).structuredContent.error.code, 'permission_denied');
    assert.ok((await call('get_external_shares', {collection: fixture.unshared})).isError);
    assert.deepEqual((await read('get_external_shares', {ref: fixture.ref})).rows, []);
    assert.deepEqual((await search({options: [fixture.child, fixture.option], extension: 'txt', min_width: 999})).resources.map(row => row.ref), [fixture.ref]);
    assert.ok((await call('search_resources', {options: [2147483647]})).isError);
    for (const query of ['!clipsearch city', '!face123', '!unknown', '!collection1 !collection2']) {
        assert.ok((await call('search_resources', {query})).isError);
    }
    for (const tool of tools) assert.equal(tool.annotations.readOnlyHint, true);
    assert.deepEqual((await read('get_system_info')).tools.sort(), expected);
    assert.ok((await read('get_resource_types')).resource_types.length);
    const customFields = await read('get_resource_type_fields', {resource_type: fixture.custom, limit: 100});
    assert.ok(customFields.fields.some(field => field.ref === fixture.custom_field && field.resource_types.includes(fixture.custom)));
    const fields = (await read('get_resource_type_fields', {resource_type: 1, limit: 100})).fields;
    assert.ok(fields.some(item => item.ref === fixture.category && item.predefined_options));
    assert.ok(!fields.some(item => item.ref === fixture.hidden));
    assert.ok((await read('get_field_options', {field: fixture.category, parent: 0})).options.some(item => item.name === 'Shoreline'));
    const img = await read('get_resource_preview', {ref: fixture.ref});
    assert.equal(img.size, screenBytes.length);
    assert.ok(img.width > 0 && img.height > 0);
    assert.equal((await call('get_resource_preview', {ref: fixture.restricted})).structuredContent.error.code, 'preview_unavailable');
    assert.deepEqual((await read('get_related_resources', {ref: fixture.ref})).resources.map(item => item.ref), [fixture.blocked]);
    const shelf = await read('search_collections', {query: fixture.id});
    assert.ok(shelf.collections.some(item => Number(item.ref) === fixture.collection && item.resource_count === 1));
    assert.ok(!shelf.collections.some(item => Number(item.ref) === fixture.unshared));
    assert.deepEqual((await read('get_collection_resources', {collection: fixture.collection})).resources.map(item => item.ref), [fixture.ref]);
    assert.ok((await call('get_collection_resources', {collection: fixture.unshared})).isError);
    assert.ok((await read('get_featured_collections')).collections.some(row => row.ref === fixture.featured));
    assert.deepEqual((await read('get_field_options', {field: fixture.category, parent: fixture.option})).options.map(row => row.ref), [fixture.child]);
    assert.deepEqual((await read('get_resource_comments', {ref: fixture.ref})).comments.map(row => row.body), [fixture.fixture_comment]);
    assert.ok((await call('get_resource_log', {ref: fixture.ref})).isError);
    const searchScope = {query: fixture.name};
    assert.equal((await read('get_resource_counts', {...searchScope, group_by: 'resource_type'})).total, 2);
    assert.equal((await read('get_resource_counts', {query: 'absent' + fixture.id})).total, 0);
    assert.ok((await call('get_resource_counts', {workflow_state: 3})).isError);
    for (const query of ['!duplicates', '!report1', '!hasdata' + fixture.hidden, '!empty999999999', '!emptyinvalid']) {
        assert.ok((await call('search_resources', {query})).isError, query);
    }
    const statistics = await read('get_field_statistics', {...searchScope, field: fixture.category});
    assert.deepEqual([statistics.applicable, statistics.populated, statistics.empty, statistics.percentage_populated], [1, 1, 0, 100]);
    const values = await read('get_field_value_counts', {...searchScope, field: fixture.category});
    assert.deepEqual(values.values.map(row => row.value).sort(), ['Pebbles', 'Shoreline']);
    assert.ok((await call('get_field_statistics', {...searchScope, field: fixture.hidden})).isError);
    const duplicates = await read('find_duplicate_resources', searchScope);
    assert.deepEqual(duplicates.groups[0].resources.map(item => item.ref), [fixture.ref, fixture.blocked]);
    assert.equal((await read('get_resource_usage', {ref: fixture.ref})).downloads, 0);
    assert.equal((await read('get_download_statistics', searchScope)).total, 0);
    assert.ok((await call('get_download_statistics', {date_from: '2025-02-31'})).isError);
    assert.ok((await call('get_field_options', {field: '1 OR 1=1'})).isError);
    assert.ok((await call('find_duplicate_resources', {limit: 1000000})).isError);
    assert.ok(resource.metadata.some(field => field.value === fixture.name));
    assert.ok(resource.alternatives.some(file => Number(file.ref) === fixture.alt));
    for (const tool of ['get_resource', 'download_resource']) {
        assert.equal((await call(tool, {ref: fixture.private})).isError, true);
    }
    assert.equal((await call('download_resource', {ref: fixture.ref, alternative: 2147483647})).isError, true);
    const original = await call('download_resource', {ref: fixture.ref});
    assert.ok(!original.isError, original.content[0].text);
    assert.equal(Buffer.from(original.content.find(item => item.type === 'resource').resource.blob, 'base64').toString(),
        fixture.original);
    const alternative = await call('download_resource', {ref: fixture.ref, alternative: fixture.alt});
    const attachment = await call('download_resource', {ref: fixture.ref, alternative: fixture.alt, delivery: 'attachment'});
    assert.equal(createHash('sha256').update(Buffer.from(attachment._meta.fileData, 'base64')).digest('hex'), fixture.digest);
    assert.ok(!attachment.content.some(item => item.type === 'resource' || item.type === 'image'));
    const link = alternative.content.find(item => item.type === 'resource_link');
    assert.ok(link, 'Large alternative must be available for streaming');
    assert.equal((await fetch(link.uri)).status, 401);
    const response = await fetch(link.uri, {headers: {Authorization: 'Bearer ' + tokens.access_token}});
    assert.equal(response.status, 200);
    assert.equal(createHash('sha256').update(Buffer.from(await response.arrayBuffer())).digest('hex'), fixture.digest);
    assert.ok((await read('get_resource_usage', {ref: fixture.ref})).downloads >= 1);
    assert.ok((await read('get_download_statistics', {...searchScope, group_by: 'month'})).groups[0].downloads >= 1);
} finally {
    await session.close();
}
// Return the disposable token to Pest over its private process pipe for revocation checks.
process.stdout.write(tokens.access_token);
