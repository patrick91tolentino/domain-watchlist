// oxlint-disable typescript/no-floating-promises -- node:test's runner awaits describe and it itself.
import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import {
    existsSync,
    mkdtempSync,
    readFileSync,
    rmSync,
    symlinkSync,
    writeFileSync,
} from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import {
    BuildRefusal,
    buildFromDisk,
    buildWalkthrough,
    findSymbolLine,
    parseChangedFiles,
    readSourceAt,
    resolveCode,
    reviewDirectly,
    toVttTime,
} from './build.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const TEMPLATE = readFileSync(path.join(HERE, 'page.html'), 'utf8');
const COMMIT = 'abc1234';
const REPO = 'https://github.com/owner/domain-watchlist';
const MERMAID_PREFIX = 'https://cdn.jsdelivr.net/npm/mermaid@11.4.1/';
// Split so the repo's own hygiene search for local paths doesn't flag this test.
const LOCAL_PATH = '/Users' + '/someone/project/notes.txt';
const REPO_SHAPE =
    /the repo URL must be exactly https:\/\/github\.com\/<owner>\/<repo>/;
const PAYLOAD = '</script><img src=x onerror=alert(1)>';

const SOURCES = {
    'app/Watchlist/DomainName.php': [
        '<?php',
        '',
        'final readonly class DomainName',
        '{',
        '    public static function tryFromInput(string $input): self',
        '    {',
        '        return new self($input);',
        '    }',
        '}',
    ].join('\n'),
    'app/Http/Controllers/WatchlistController.php': [
        '<?php',
        '',
        'class WatchlistController',
        '{',
        '    public function destroy(): void',
        '    {',
        "        DomainName::tryFromInput('x');",
        '    }',
        '}',
    ].join('\n'),
    'routes/web.php': "<?php\n\nRoute::get('/', fn () => 'home');\n",
    'tests/Unit/DomainNameTest.php':
        "<?php\n\nit('accepts a name', fn () => true);\n",
    'tests/Feature/WatchlistTest.php':
        "<?php\n\nit('removes', fn () => true);\n",
};

const FLOW = [
    'flowchart TD',
    '  %% source x_cancel: app/Http/Controllers/WatchlistController.php#destroy',
    '  s1["Log in"] --> s2["Paste a mixed list"]',
    '  s2 -. "Cancel" .-> x_cancel["Nothing removed"]:::alt',
    '  classDef alt stroke-dasharray: 5 5',
].join('\n');

const STATES = [
    'stateDiagram-v2',
    '  state "Queued" as Queued',
    '  state "Looking up" as LookingUp',
    '  [*] --> Queued : added from a paste',
    '  Queued --> LookingUp : worker takes the job',
].join('\n');

function validNarration() {
    return {
        title: 'Sample',
        kind: 'walkthrough',
        build: '',
        purpose: 'Test data.',
        steps: [
            {
                id: 's1',
                step: 'Log in',
                explain: 'Sign in as e2e-1@example.com.',
                states: [],
                code: ['routes/web.php'],
                tests: ['tests/Feature/WatchlistTest.php'],
            },
            {
                id: 's2',
                step: 'Paste a mixed list',
                explain: 'Paste the names.',
                states: ['Queued'],
                code: ['app/Watchlist/DomainName.php#tryFromInput'],
                tests: ['tests/Unit/DomainNameTest.php'],
            },
        ],
        stateProofs: { LookingUp: ['tests/Unit/DomainNameTest.php'] },
        checks: ['Nothing invalid was added.'],
    };
}

function validInput(overrides = {}) {
    return {
        narration: validNarration(),
        flowText: FLOW,
        stateText: STATES,
        chapters: [
            { id: 's1', startMs: 0, endMs: 1000 },
            { id: 's2', startMs: 1000, endMs: 2500 },
        ],
        screenshots: ['s1.png'],
        hasVideo: false,
        template: TEMPLATE,
        readSource: (file) => SOURCES[file] ?? null,
        changedFiles: [],
        repo: REPO,
        commit: COMMIT,
        ...overrides,
    };
}

function modified(...paths) {
    return paths.map((file) => ({ path: file, deleted: false }));
}

function withNarration(change) {
    const narration = validNarration();
    change(narration);
    return validInput({ narration });
}

function withSources(extra) {
    return (file) => extra[file] ?? SOURCES[file] ?? null;
}

function assertRefused(input, pattern) {
    assert.throws(
        () => buildWalkthrough(input),
        (error) => error instanceof BuildRefusal && pattern.test(error.message),
    );
}

function inlineData(html) {
    const match = html.match(
        /<script type="application\/json" id="walkthrough-data">([\s\S]*?)<\/script>/,
    );
    return JSON.parse(match[1]);
}

describe('WebVTT', () => {
    it('writes HH:MM:SS.mmm', () => {
        assert.equal(toVttTime(0), '00:00:00.000');
        assert.equal(toVttTime(59_999), '00:00:59.999');
        assert.equal(toVttTime(3_723_004), '01:02:03.004');
    });

    it('writes one WebVTT cue per step, titled with its id and name', () => {
        const { vtt } = buildWalkthrough(validInput());
        assert.match(vtt, /^WEBVTT\n\n/);
        assert.match(
            vtt,
            /s2\n00:00:01\.000 --> 00:00:02\.500\ns2 · Paste a mixed list/,
        );
    });
});

describe('findSymbolLine', () => {
    it('finds the line that defines a function, class, enum or const', () => {
        const source = SOURCES['app/Watchlist/DomainName.php'];
        assert.equal(findSymbolLine(source, 'tryFromInput'), 5);
        assert.equal(findSymbolLine(source, 'DomainName'), 3);
        assert.equal(
            findSymbolLine('x\nenum NameRejection: string', 'NameRejection'),
            2,
        );
        assert.equal(
            findSymbolLine(
                'export const RemoveDialog = () => null;',
                'RemoveDialog',
            ),
            1,
        );
    });

    it('returns line 1 when there is no symbol', () => {
        assert.equal(findSymbolLine('<?php', null), 1);
    });

    it('returns null for a missing symbol or a longer name that starts with it', () => {
        const source = SOURCES['app/Watchlist/DomainName.php'];
        assert.equal(findSymbolLine(source, 'fromInput'), null);
        assert.equal(findSymbolLine(source, 'tryFrom'), null);
    });

    it('ignores a mention in a comment or a string', () => {
        const mentions = [
            '<?php',
            '// the function handle runs first',
            '/* function handle */',
            ' * function handle, in a docblock',
            '# function handle',
            "$label = 'function handle';",
            '$other = "class handle"; // const handle',
        ].join('\n');
        assert.equal(findSymbolLine(mentions, 'handle'), null);
        const defined = `${mentions}\n#[Override] public function handle(): void {}`;
        assert.equal(findSymbolLine(defined, 'handle'), 8);
    });

    it('returns null for a name that is only called, never defined', () => {
        const caller = SOURCES['app/Http/Controllers/WatchlistController.php'];
        assert.equal(findSymbolLine(caller, 'tryFromInput'), null);
    });
});

/** @type {Array<[string, ReturnType<typeof validInput>, RegExp]>} */
const REFUSAL_CASES = [
    [
        'a step with no explain',
        withNarration((n) => (n.steps[0].explain = ' ')),
        /s1 has no explain/,
    ],
    [
        'a step with no code',
        withNarration((n) => (n.steps[1].code = [])),
        /s2 has no code/,
    ],
    [
        'a step with no tests',
        withNarration((n) => (n.steps[1].tests = [])),
        /s2 has no tests/,
    ],
    [
        'a step with no states list',
        withNarration((n) => delete n.steps[0].states),
        /s1 has no states list/,
    ],
    [
        'a step with no title',
        withNarration((n) => (n.steps[1].step = ' ')),
        /s2 has no title/,
    ],
    [
        'a narration with no checks list',
        withNarration((n) => delete n.checks),
        /the narration has no checks list/,
    ],
    [
        'ids out of order',
        withNarration((n) => (n.steps[1].id = 's3')),
        /ids must be s1…sN in order/,
    ],
    [
        'a step with no chapter',
        validInput({ chapters: [{ id: 's1', startMs: 0, endMs: 1000 }] }),
        /s2 has no chapter/,
    ],
    [
        'chapters out of time order',
        validInput({
            chapters: [
                { id: 's1', startMs: 0, endMs: 1000 },
                { id: 's2', startMs: 500, endMs: 2500 },
            ],
        }),
        /time order/,
    ],
    [
        'a chapter whose start is not before its end',
        validInput({
            chapters: [
                { id: 's1', startMs: 1000, endMs: 1000 },
                { id: 's2', startMs: 1000, endMs: 2500 },
            ],
        }),
        /chapter s1 needs startMs < endMs/,
    ],
    [
        'a flow box with no step',
        validInput({ flowText: `${FLOW}\n  s2 --> s3["Extra"]` }),
        /flow.mmd uses s3/,
    ],
    [
        'a dashed box with no source line',
        validInput({ flowText: FLOW.replace(/^.*%% source.*$/m, '') }),
        /dashed box x_cancel with no %% source line/,
    ],
    [
        'a code file that does not exist',
        withNarration((n) => (n.steps[0].code = ['app/Missing.php'])),
        /app\/Missing.php names a file that doesn't exist/,
    ],
    [
        'a code symbol that is not defined',
        withNarration(
            (n) =>
                (n.steps[1].code = ['app/Watchlist/DomainName.php#fromString']),
        ),
        /#fromString names a symbol that isn't defined/,
    ],
    [
        'a code symbol that is only called there',
        withNarration(
            (n) =>
                (n.steps[1].code = [
                    'app/Http/Controllers/WatchlistController.php#tryFromInput',
                ]),
        ),
        /#tryFromInput names a symbol that isn't defined/,
    ],
    [
        'a symbol mentioned only in a comment',
        {
            ...withNarration(
                (n) => (n.steps[0].code = ['routes/web.php#handle']),
            ),
            readSource: withSources({
                'routes/web.php': '<?php\n// the function handle runs\n',
            }),
        },
        /#handle names a symbol that isn't defined/,
    ],
    [
        'a source line whose symbol is not defined',
        validInput({ flowText: FLOW.replace('#destroy', '#cancel') }),
        /#cancel names a symbol that isn't defined/,
    ],
    [
        'a test file that does not exist',
        withNarration((n) => (n.steps[1].tests = ['tests/Missing.php'])),
        /tests\/Missing.php names a file that doesn't exist/,
    ],
    [
        'a state proof file that does not exist',
        withNarration((n) => (n.stateProofs.LookingUp = ['tests/Gone.php'])),
        /tests\/Gone.php names a file that doesn't exist/,
    ],
    [
        'a step state that is not in D3',
        withNarration((n) => (n.steps[1].states = ['Paused'])),
        /s2 shows state Paused, which isn't in state-machine.mmd/,
    ],
    [
        'a D3 state that no step shows and no test proves',
        withNarration((n) => (n.stateProofs = {})),
        /state LookingUp is neither shown by a step nor named in stateProofs/,
    ],
    [
        'a local path in the narration',
        withNarration((n) => (n.steps[0].explain = `See ${LOCAL_PATH}`)),
        /the narration contains a local path/,
    ],
    [
        'an email outside example.com in the narration',
        withNarration((n) => (n.checks = ['Ask reviewer@example.org.'])),
        /the narration contains an email address outside @example.com/,
    ],
    [
        'a local path in an excerpt',
        validInput({
            readSource: withSources({
                'routes/web.php': `<?php\n// ${LOCAL_PATH}\n`,
            }),
        }),
        /the excerpt of routes\/web.php contains a local path/,
    ],
    [
        'an email outside example.com in an excerpt',
        validInput({
            readSource: withSources({
                'routes/web.php': "<?php\n$to = 'ops@example.net';\n",
            }),
        }),
        /the excerpt of routes\/web.php contains an email address outside @example.com/,
    ],
    [
        'a path outside the repository',
        withNarration((n) => (n.steps[0].code = ['../outside.php'])),
        /outside the repository/,
    ],
    [
        'a repo URL that is not https',
        validInput({ repo: 'javascript:alert(1)' }),
        REPO_SHAPE,
    ],
    [
        'a repo URL with user info or a token (T14)',
        validInput({
            repo: 'https://x:tok@github.com/owner/domain-watchlist',
        }),
        REPO_SHAPE,
    ],
    [
        'a repo URL with an odd-case host',
        validInput({ repo: 'https://GitHub.com/owner/domain-watchlist' }),
        REPO_SHAPE,
    ],
    [
        'a repo URL with a port',
        validInput({
            repo: 'https://github.com:443/owner/domain-watchlist',
        }),
        REPO_SHAPE,
    ],
    [
        'a repo URL on another host',
        validInput({ repo: 'https://gitlab.com/owner/domain-watchlist' }),
        REPO_SHAPE,
    ],
    [
        'a commit that is not a hex SHA',
        validInput({ commit: 'HEAD' }),
        /the commit must be a hex SHA/,
    ],
    [
        'a state proof for a state that is not in D3',
        withNarration(
            (n) => (n.stateProofs.Paused = ['tests/Unit/DomainNameTest.php']),
        ),
        /stateProofs names Paused, which isn't in state-machine.mmd/,
    ],
];

describe('refusals', () => {
    for (const [name, input, pattern] of REFUSAL_CASES) {
        it(`refuses ${name}`, () => assertRefused(input, pattern));
    }

    it('accepts the valid input, example.com addresses included', () => {
        assert.doesNotThrow(() => buildWalkthrough(validInput()));
    });
});

describe('the command line', () => {
    it('refuses a bad commit before any git command can run', () => {
        const scratch = mkdtempSync(path.join(os.tmpdir(), 'walkthrough-cli-'));
        const written = path.join(scratch, 'written');
        try {
            const result = spawnSync(
                process.execPath,
                [
                    path.join(HERE, 'build.mjs'),
                    `--commit=--output=${written}`,
                    `--recording=${path.join(HERE, 'sample')}`,
                    `--out=${path.join(scratch, 'out')}`,
                    `--repo=${REPO}`,
                ],
                { encoding: 'utf8' },
            );
            assert.equal(result.status, 1);
            assert.match(result.stderr, /the commit must be a hex SHA/);
            assert.ok(!existsSync(written), 'git wrote no file');
        } finally {
            rmSync(scratch, { recursive: true, force: true });
        }
    });

    it('exits with code 1 and names the problem when run from the command line', () => {
        const result = spawnSync(
            process.execPath,
            [path.join(HERE, 'build.mjs')],
            { encoding: 'utf8' },
        );
        assert.equal(result.status, 1);
        assert.match(result.stderr, /--recording is required/);
    });
});

describe('Review directly', () => {
    it('lists changed files no step or source line names, under Review directly', () => {
        const changed = modified(
            'app/Watchlist/DomainName.php',
            'app/Http/Controllers/WatchlistController.php',
            'app/Models/User.php',
            'resources/js/app.tsx',
            'routes/web.php',
            'tests/Unit/DomainNameTest.php',
            'docs/plan/README.md',
            'composer.json',
        );
        const { merged } = buildWalkthrough(
            validInput({ changedFiles: changed }),
        );
        assert.deepEqual(merged.review.reviewDirectly, [
            {
                path: 'app/Models/User.php',
                deleted: false,
                url: `${REPO}/blob/${COMMIT}/app/Models/User.php`,
            },
            {
                path: 'resources/js/app.tsx',
                deleted: false,
                url: `${REPO}/blob/${COMMIT}/resources/js/app.tsx`,
            },
        ]);
    });

    it('filters only by the reviewed directories', () => {
        const context = { repo: REPO, commit: COMMIT };
        const listed = reviewDirectly(
            modified(
                'bootstrap/app.php',
                'config/a.php',
                'database/b.php',
                'e2e/x.ts',
            ),
            [],
            context,
        );
        assert.deepEqual(
            listed.map((file) => file.path),
            ['bootstrap/app.php', 'config/a.php', 'database/b.php'],
        );
    });
});

describe('a file deleted since the kit', () => {
    it('lists a file deleted since the kit as deleted, without a link', () => {
        const changed = parseChangedFiles(
            'M\tapp/Models/User.php\nD\tapp/Http/Controllers/DashboardController.php\n',
        );
        const listed = reviewDirectly(changed, [], {
            repo: REPO,
            commit: COMMIT,
        });
        assert.deepEqual(listed, [
            {
                path: 'app/Http/Controllers/DashboardController.php',
                deleted: true,
                url: null,
            },
            {
                path: 'app/Models/User.php',
                deleted: false,
                url: `${REPO}/blob/${COMMIT}/app/Models/User.php`,
            },
        ]);
    });
});

describe('the merge', () => {
    it('merges the timings, the screenshots, the code and the tests into the narration', () => {
        const { merged } = buildWalkthrough(validInput());
        const [login, paste] = merged.steps;
        assert.equal(merged.build, COMMIT);
        assert.equal(merged.repo, REPO);
        assert.deepEqual([paste.startMs, paste.endMs], [1000, 2500]);
        assert.equal(login.screenshot, 'screens/s1.png');
        assert.equal(paste.screenshot, null);
        assert.equal(login.review.code[0].line, 1);
        assert.equal(
            login.review.code[0].url,
            `${REPO}/blob/${COMMIT}/routes/web.php#L1`,
        );
        assert.equal(paste.review.code[0].line, 5);
        assert.equal(
            paste.review.code[0].url,
            `${REPO}/blob/${COMMIT}/app/Watchlist/DomainName.php#L5`,
        );
        assert.match(
            paste.review.code[0].excerpt,
            /^ {4}public static function tryFromInput/,
        );
        assert.equal(
            paste.review.tests[0].url,
            `${REPO}/blob/${COMMIT}/tests/Unit/DomainNameTest.php`,
        );
        assert.deepEqual(
            merged.review.states.map((state) => state.id),
            ['Queued', 'LookingUp'],
        );
        assert.equal(merged.review.sources.x_cancel.line, 5);
        assert.equal(
            merged.review.stateProofs.LookingUp[0].path,
            'tests/Unit/DomainNameTest.php',
        );
    });
});

describe('excerpts', () => {
    it('cuts an excerpt at 40 lines', () => {
        const long = Array.from(
            { length: 100 },
            (_, index) => `// line ${index + 1}`,
        ).join('\n');
        const { merged } = buildWalkthrough(
            validInput({ readSource: withSources({ 'routes/web.php': long }) }),
        );
        assert.equal(
            merged.steps[0].review.code[0].excerpt.split('\n').length,
            40,
        );
    });
});

describe('the page', () => {
    it('keeps a script tag in an explanation or an excerpt inert', () => {
        const input = withNarration(
            (n) => (n.steps[1].explain = `Paste ${PAYLOAD} and $& stays.`),
        );
        input.readSource = withSources({
            'routes/web.php': `<?php\n// ${PAYLOAD}\n`,
        });
        const { html } = buildWalkthrough(input);
        const count = (text) => text.split('</script>').length;
        assert.equal(count(html), count(TEMPLATE));
        assert.ok(!html.includes('<img src=x'));
        const data = inlineData(html);
        assert.equal(data.steps[1].explain, `Paste ${PAYLOAD} and $& stays.`);
        assert.ok(data.steps[0].review.code[0].excerpt.includes(PAYLOAD));
    });

    it('puts text into the page only as text', () => {
        assert.ok(
            !/innerHTML|outerHTML|insertAdjacentHTML|document\.write/.test(
                TEMPLATE,
            ),
        );
    });

    it('builds the chapter track from the inlined chapters, so a local file fetches nothing', () => {
        const { html, vtt } = buildWalkthrough(validInput());
        assert.equal(inlineData(html).chapterTrack, vtt);
        assert.ok(!/src\s*=\s*['"]chapters\.vtt['"]/.test(TEMPLATE));
        assert.match(
            TEMPLATE,
            /URL\.createObjectURL\(\s*new Blob\(\[data\.chapterTrack\]/,
        );
    });

    it('inlines the diagrams and marks the missing video', () => {
        const data = inlineData(buildWalkthrough(validInput()).html);
        assert.equal(data.video, null);
        assert.equal(data.diagrams.flow, FLOW);
        assert.equal(data.diagrams.states, STATES);
    });
});

describe("the page's only third-party script (T20)", () => {
    it('loads Mermaid from jsDelivr at a pinned version with an integrity hash (T20)', () => {
        const { html } = buildWalkthrough(validInput());
        const scripts = [
            ...html.matchAll(/<script\b[^>]*\bsrc="([^"]+)"[^>]*>/g),
        ];
        assert.equal(scripts.length, 1);
        assert.ok(scripts[0][1].startsWith(MERMAID_PREFIX));
        assert.match(scripts[0][0], /\bintegrity="sha384-[A-Za-z0-9+/]{64}"/);
        assert.match(scripts[0][0], /\bcrossorigin="anonymous"/);
    });

    it('loads nothing from anywhere except jsDelivr', () => {
        const external = [
            ...TEMPLATE.matchAll(/\b(?:src|href)="(https?:[^"]+)"/g),
        ].map((match) => match[1]);
        assert.ok(external.every((url) => url.startsWith(MERMAID_PREFIX)));
        assert.ok(!/@import|url\(\s*['"]?https?:/.test(TEMPLATE));
    });

    it('runs Mermaid at its strict security level', () => {
        assert.match(TEMPLATE, /securityLevel: 'strict'/);
    });
});

describe('the sample', () => {
    it('builds every output from the sample data and the files in this repository', () => {
        const out = mkdtempSync(path.join(os.tmpdir(), 'walkthrough-'));
        const sample = path.join(HERE, 'sample');
        try {
            buildFromDisk({
                root: path.join(HERE, '..', '..'),
                narration: path.join(sample, 'narration.json'),
                flow: path.join(sample, 'flow.mmd'),
                states: path.join(sample, 'state-machine.mmd'),
                recording: sample,
                out,
                changedFiles: modified('app/Models/User.php'),
                repo: REPO,
                commit: execFileSync('git', ['rev-parse', 'HEAD'], {
                    cwd: HERE,
                    encoding: 'utf8',
                }).trim(),
            });
            for (const file of [
                'index.html',
                'chapters.vtt',
                'narration.json',
                'flow.mmd',
                'state-machine.mmd',
            ]) {
                assert.ok(
                    existsSync(path.join(out, file)),
                    `${file} is written`,
                );
            }
        } finally {
            rmSync(out, { recursive: true, force: true });
        }
    });
});

function git(cwd, ...args) {
    const identity = [
        '-c',
        'user.name=Test',
        '-c',
        'user.email=test@example.com',
    ];
    return execFileSync(
        'git',
        [...identity, '-c', 'commit.gpgsign=false', ...args],
        {
            cwd,
            encoding: 'utf8',
        },
    ).trim();
}

function repositoryWithStrayFiles(root, outside) {
    writeFileSync(
        path.join(outside, 'secret.php'),
        '<?php\nfunction secret() {}\n',
    );
    writeFileSync(path.join(root, 'routes.php'), '<?php\nfunction home() {}\n');
    writeFileSync(path.join(root, '.gitignore'), '.env\n');
    symlinkSync(
        path.join(outside, 'secret.php'),
        path.join(root, 'linked.php'),
    );
    git(root, 'init', '-q');
    git(root, 'add', 'routes.php', '.gitignore', 'linked.php');
    git(root, 'commit', '-q', '-m', 'test');
    writeFileSync(path.join(root, '.env'), 'APP_KEY=base64:not-a-real-key\n');
    writeFileSync(
        path.join(root, 'untracked.php'),
        '<?php\nfunction draft() {}\n',
    );
    return git(root, 'rev-parse', 'HEAD');
}

describe('reading the sources from the commit', () => {
    it('refuses a symlinked, an ignored and an untracked file, and reads a committed one', () => {
        const root = mkdtempSync(path.join(os.tmpdir(), 'walkthrough-repo-'));
        const outside = mkdtempSync(
            path.join(os.tmpdir(), 'walkthrough-outside-'),
        );
        try {
            const commit = repositoryWithStrayFiles(root, outside);
            const context = {
                readSource: readSourceAt(root, commit),
                repo: REPO,
                commit,
            };
            assert.match(
                resolveCode('routes.php#home', context).ref.excerpt,
                /function home/,
            );
            for (const ref of ['linked.php', '.env', 'untracked.php']) {
                assert.match(
                    resolveCode(ref, context).problem ?? '',
                    /names a file that doesn't exist in commit/,
                    ref,
                );
            }
        } finally {
            rmSync(root, { recursive: true, force: true });
            rmSync(outside, { recursive: true, force: true });
        }
    });
});
