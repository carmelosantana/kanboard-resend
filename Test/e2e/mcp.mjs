// Live check of the resend_status tool over real MCP, against a throwaway Kanboard with McpServer 0.7.0 or later. It saves a fake key and
// switches the mail transport. PHP there must see RESEND_API_URL pointing at a mock on 127.0.0.1 that appends one line per
// request to /tmp/resend-mock.log and answers with the status in /tmp/resend-mock.status; putenv() in data/config.php does it.
// KB_CONTAINER=<container> KB_PORT=<loopback port> node Test/e2e/mcp.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';

const container = process.env.KB_CONTAINER;
const origin = 'http://127.0.0.1:' + Number(process.env.KB_PORT);
const php = (code, ...args) => execFileSync('docker', ['exec', '-i', '-u', 'nginx', container, 'php', '--', ...args],
    {input: "<?php require '/var/www/app/app/common.php';\n" + code, encoding: 'utf8'});
const tokens = {};
let id = 0;

async function rpc(path, who, method, params = {}) {
    const response = await fetch(origin + path, {
        method: 'POST', redirect: 'manual',
        headers: {Authorization: 'Bearer ' + tokens[who], 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream'},
        body: JSON.stringify({jsonrpc: '2.0', id: ++id, method, params}),
    });
    return {status: response.status, ...(response.status === 200 ? await response.json() : {})};
}
async function call(who, name, args, path = '/mcp') {
    const reply = await rpc(path, who, 'tools/call', {name, arguments: args});
    assert.ok(reply.result && !reply.result.isError, `${who} ${name}: ${JSON.stringify(reply)}`);
    return JSON.parse(reply.result.content[0].text);
}
async function refused(who, name, args, pattern, path = '/mcp') {
    const reply = await rpc(path, who, 'tools/call', {name, arguments: args});
    const text = reply.error?.message ?? (reply.result?.isError ? reply.result.content[0].text : '');
    assert.match(text, pattern, `${who} ${name} was not refused: ${JSON.stringify(reply)}`);
}
/** A signed-in browser session, with the cookies Kanboard sets. */
async function signIn(username, password) {
    const jar = new Map();
    const go = async (url, options = {}) => {
        const response = await fetch(new URL(url, origin), {redirect: 'manual', ...options, headers: {Cookie: [...jar].map(c => c.join('=')).join('; '), ...options.headers}});
        for (const cookie of response.headers.getSetCookie()) {
            const [, name, value] = /^([^=]+)=([^;]*)/.exec(cookie);
            jar.set(name, value);
        }
        return response;
    };
    const form = await (await go('/?controller=AuthController&action=login')).text();
    const csrf_token = /name="csrf_token" value="([^"]+)"/.exec(form)[1];
    const reply = await go('/?controller=AuthController&action=check', {method: 'POST', body: new URLSearchParams({csrf_token, username, password})});
    assert.equal(reply.status, 302, 'sign in as ' + username);
    assert.equal((await go('/?controller=DashboardController&action=show')).status, 200, username + ' is signed in');
    return go;
}

const KEY = 're_Zq9Xw7Kv5Jt3Hb8Nd2Lm';
Object.assign(tokens, JSON.parse(php(`
    $tokens = new Kanboard\\Plugin\\McpServer\\Auth\\TokenStore($container['db']);
    $manager = $container['userModel']->create(['username' => 'resend.manager', 'role' => Kanboard\\Core\\Security\\Role::APP_MANAGER]);
    foreach (['admin' => 1, 'resend.manager' => $manager] as $username => $id) {
        foreach (['write', 'read'] as $scope) {
            $issued[$username . ($scope === 'read' ? 'Read' : '')] = $username . ':' . $tokens->issue($id, $scope, $scope, null)['token'];
        }
    }
    $container['configModel']->save(['mail_transport' => 'smtp', 'mail_sender_address' => 'kanboard@example.org', 'resend_api_key' => '',
        'application_url' => $argv[1] . '/']);
    echo json_encode($issued);
`, origin)));
const inside = command => execFileSync('docker', ['exec', container, 'sh', '-c', command], {encoding: 'utf8'});
const requests = () => Number(inside('cat /tmp/resend-mock.log 2>/dev/null | wc -l'));
const replies = [];
const check = async who => {
    const status = await call(who, 'resend_status', {action: 'check'}, '/mcp/admin');
    replies.push(JSON.stringify(status));
    return status;
};
const started = requests();

// 1. Only on the admin endpoint, for a read-only token too.
for (const who of ['admin', 'adminRead']) {
    assert.ok((await rpc('/mcp/admin', who, 'tools/list')).result.tools.some(t => t.name === 'resend_status'), who);
    assert.ok(!(await rpc('/mcp', who, 'tools/list')).result.tools.some(t => t.name === 'resend_status'), who);
}
// 2. An app manager cannot reach it on either endpoint.
for (const who of ['resend.manager', 'resend.managerRead']) {
    assert.equal((await rpc('/mcp/admin', who, 'tools/call', {name: 'resend_status', arguments: {action: 'check'}})).status, 403);
    await refused(who, 'resend_status', {action: 'check'}, /unknown tool|not found/i);
}
console.log('PASS tools/list: resend_status on /mcp/admin only; an app manager gets 403');

// 3. No key, then one saved on the settings page.
let status = await check('adminRead');
assert.deepEqual(status.problems, ['no_api_key', 'not_active_transport', 'custom_api_url']);
assert.equal(status.api_key, 'none');
const admin = await signIn('admin', 'admin');
const page = await (await admin('/?controller=ResendSettingsController&action=show&plugin=Resend')).text();
const csrf_token = /name="csrf_token" value="([^"]+)"/.exec(page)[1];
const saved = await admin('/?controller=ResendSettingsController&action=save&plugin=Resend', {
    method: 'POST', body: new URLSearchParams({csrf_token, api_key: KEY, from_address: 'noreply@mail.example.org', from_name: 'Projects'}),
});
assert.equal(saved.status, 302);
status = await check('admin');
assert.deepEqual(status.problems, ['not_active_transport', 'custom_api_url']);
assert.deepEqual([status.api_key, status.from_address, status.from_address_source], ['stored', 'noreply@mail.example.org', 'resend']);
assert.equal((await admin(status.settings_url)).status, 200);

// 4. Resend active: only the mock's address is left to report, and the mock never heard from the tool.
php(`$container['configModel']->save(['mail_transport' => 'resend']);`);
status = await check('adminRead');
assert.deepEqual([status.ready, status.problems, status.custom_api_url], [false, ['custom_api_url'], true]);
assert.equal(requests(), started);
for (const reply of replies) {
    for (let i = 3; i <= KEY.length - 4; i++) assert.ok(!reply.includes(KEY.slice(i, i + 4)), 'part of the key was returned');
    assert.ok(!reply.includes('127.0.0.1:9'), 'the custom API URL was returned');
}
console.log('PASS check: problems follow the settings page, no part of the key returned, 0 requests to the API');

// 5. What a test-send button reads after Kanboard's own mail client sends.
const send = code => {
    inside(`echo ${code} > /tmp/resend-mock.status`);
    return JSON.parse(php(`$transport = $container['emailClient']->getTransport('resend');
        $transport->sendEmail('someone@example.org', 'Someone', 'Test', '<p>Test</p>', 'Admin');
        echo json_encode($transport->lastResult());`));
};
assert.deepEqual(send(200), {ok: true, http_status: 200, error: null});
const refusal = send(403);
assert.deepEqual([refusal.ok, refusal.http_status], [false, 403]);
assert.match(refusal.error, /HTTP 403: .*\[redacted\]/);
assert.ok(!refusal.error.includes(KEY));
assert.equal(requests(), started + 2);
console.log('PASS lastResult: accepted, then a 403 whose body repeated the key comes back redacted');
