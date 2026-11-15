import {
    copyFileSync,
    existsSync,
    mkdirSync,
    readdirSync,
    readFileSync,
    writeFileSync,
} from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parseArgs } from 'node:util';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const EXCERPT_LINES = 40;
const REVIEWED_DIRECTORIES = [
    'app/',
    'bootstrap/',
    'config/',
    'database/',
    'routes/',
    'resources/',
];
const GITHUB_REPO = /^https:\/\/github\.com\/[\w.-]+\/[\w.-]+$/;
const DATA_PLACEHOLDER = '__WALKTHROUGH_DATA__';
const LOCAL_PATH = /\/Users\//;
const EMAIL = /[\w.+-]+@([\w-]+(?:\.[\w-]+)+)/g;
const ALLOWED_EMAIL_DOMAIN = 'example.com';

export class BuildRefusal extends Error {
    constructor(problems) {
        super(`refused to build:\n- ${problems.join('\n- ')}`);
        this.problems = problems;
    }
}

export function toVttTime(ms) {
    const total = Math.round(ms);
    const pad = (value, width) => String(value).padStart(width, '0');
    const hours = Math.floor(total / 3_600_000);
    const minutes = Math.floor((total % 3_600_000) / 60_000);
    const seconds = Math.floor((total % 60_000) / 1000);
    return `${pad(hours, 2)}:${pad(minutes, 2)}:${pad(seconds, 2)}.${pad(total % 1000, 3)}`;
}

export function findSymbolLine(source, symbol) {
    if (!symbol) {
        return 1;
    }
    const escaped = symbol.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const definition = new RegExp(
        `\\b(?:function|class|enum|const)\\s+${escaped}(?![\\w$])`,
    );
    const index = source
        .split('\n')
        .findIndex((line) => definition.test(codeOnly(line)));
    return index === -1 ? null : index + 1;
}

// A mention in a comment or a string isn't a definition; PHP attributes (#[...]) are code.
function codeOnly(line) {
    if (/^(?:\/\/|#(?!\[)|\*|\/\*)/.test(line.trim())) {
        return '';
    }
    return line
        .replace(/'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"|`(?:[^`\\]|\\.)*`/g, "''")
        .replace(/\/\*.*?\*\//g, '')
        .replace(/\/\/.*$/, '');
}

export function parseFlow(text) {
    const sources = new Map();
    const body = [];
    for (const line of text.split('\n')) {
        const source = line.match(/^\s*%%\s*source\s+([\w-]+)\s*:\s*(\S+)\s*$/);
        if (source) {
            sources.set(source[1], source[2]);
        } else if (!/^\s*%%/.test(line)) {
            body.push(line.replace(/"[^"]*"/g, '""'));
        }
    }
    const code = body.join('\n');
    const stepIds = new Set(code.match(/\bs\d+\b/g) ?? []);
    const altIds = [...code.matchAll(/([A-Za-z_][\w-]*)[^\s:]*:::alt\b/g)].map(
        (match) => match[1],
    );
    return { sources, stepIds: [...stepIds], altIds: [...new Set(altIds)] };
}

export function parseStates(text) {
    return [
        ...text.matchAll(/^\s*state\s+"([^"]*)"\s+as\s+([A-Za-z_]\w*)\s*$/gm),
    ].map((match) => ({
        id: match[2],
        label: match[1],
    }));
}

export function privacyProblems(label, text) {
    const problems = [];
    if (LOCAL_PATH.test(text)) {
        problems.push(`${label} contains a local path`);
    }
    for (const match of text.matchAll(EMAIL)) {
        if (match[1].toLowerCase() !== ALLOWED_EMAIL_DOMAIN) {
            problems.push(
                `${label} contains an email address outside @${ALLOWED_EMAIL_DOMAIN}`,
            );
        }
    }
    return problems;
}

function blobUrl(context, filePath, line) {
    const anchor = line === null ? '' : `#L${line}`;
    return `${context.repo}/blob/${context.commit}/${encodeURI(filePath)}${anchor}`;
}

function readReferenced(ref, context) {
    const [filePath, symbol = null] = ref.split('#');
    if (path.isAbsolute(filePath) || filePath.split('/').includes('..')) {
        return { problem: `${ref} names a path outside the repository` };
    }
    const source = context.readSource(filePath);
    if (source === null) {
        return {
            problem: `${ref} names a file that doesn't exist in commit ${context.commit} (or isn't a regular file there)`,
        };
    }
    const line = findSymbolLine(source, symbol);
    if (line === null) {
        return {
            problem: `${ref} names a symbol that isn't defined in ${filePath}`,
        };
    }
    return { filePath, symbol, line, source };
}

export function resolveCode(ref, context) {
    const found = readReferenced(ref, context);
    if (found.problem) {
        return found;
    }
    const excerpt = found.source
        .split('\n')
        .slice(found.line - 1, found.line - 1 + EXCERPT_LINES)
        .join('\n');
    const problems = privacyProblems(`the excerpt of ${ref}`, excerpt);
    if (problems.length > 0) {
        return { problem: problems.join('; ') };
    }
    const { filePath, symbol, line } = found;
    return {
        ref: {
            ref,
            path: filePath,
            symbol,
            line,
            excerpt,
            url: blobUrl(context, filePath, line),
        },
    };
}

export function resolveTest(ref, context) {
    const found = readReferenced(ref, context);
    if (found.problem) {
        return found;
    }
    const line = found.symbol ? found.line : null;
    return {
        ref: {
            ref,
            path: found.filePath,
            symbol: found.symbol,
            url: blobUrl(context, found.filePath, line),
        },
    };
}

function resolveAll(refs, resolve, context, problems) {
    return refs.flatMap((ref) => {
        const result = resolve(ref, context);
        if (result.problem) {
            problems.push(result.problem);
            return [];
        }
        return [result.ref];
    });
}

function listOf(value) {
    return Array.isArray(value) ? value : [];
}

function isFilledList(value) {
    return listOf(value).length > 0;
}

function isFilledText(value) {
    return typeof value === 'string' && value.trim() !== '';
}

function checksProblems(narration) {
    return Array.isArray(narration.checks)
        ? []
        : ['the narration has no checks list'];
}

export function stepProblems(steps) {
    const problems = [];
    steps.forEach((step, index) => {
        const expected = `s${index + 1}`;
        if (step.id !== expected) {
            problems.push(
                `step ${index + 1} has id "${step.id}"; the ids must be s1…sN in order (expected ${expected})`,
            );
        }
        if (!isFilledText(step.step)) {
            problems.push(`${step.id} has no title`);
        }
        if (!isFilledText(step.explain)) {
            problems.push(`${step.id} has no explain`);
        }
        if (!Array.isArray(step.states)) {
            problems.push(`${step.id} has no states list`);
        }
        if (!isFilledList(step.code)) {
            problems.push(`${step.id} has no code`);
        }
        if (!isFilledList(step.tests)) {
            problems.push(`${step.id} has no tests`);
        }
    });
    return problems;
}

export function chapterProblems(steps, chapters) {
    const byId = new Map(chapters.map((chapter) => [chapter.id, chapter]));
    const problems = [];
    let previousEnd = -Infinity;
    for (const step of steps) {
        const chapter = byId.get(step.id);
        if (!chapter) {
            problems.push(`${step.id} has no chapter in chapters.json`);
            continue;
        }
        const { startMs, endMs } = chapter;
        if (
            !Number.isFinite(startMs) ||
            !Number.isFinite(endMs) ||
            startMs >= endMs
        ) {
            problems.push(
                `chapter ${step.id} needs startMs < endMs (got ${startMs} and ${endMs})`,
            );
        } else if (startMs < previousEnd) {
            problems.push(
                `chapter ${step.id} starts before the previous chapter ends: chapters must be in time order`,
            );
        }
        previousEnd = Number.isFinite(endMs) ? endMs : previousEnd;
    }
    return problems;
}

export function flowProblems(flow, steps) {
    const stepIds = new Set(steps.map((step) => step.id));
    const problems = flow.stepIds
        .filter((id) => !stepIds.has(id))
        .map((id) => `flow.mmd uses ${id}, which has no step`);
    for (const id of flow.altIds) {
        if (!flow.sources.has(id)) {
            problems.push(
                `flow.mmd has a dashed box ${id} with no %% source line`,
            );
        }
    }
    return problems;
}

export function stateProblems(narration, states) {
    const known = new Set(states.map((state) => state.id));
    const proven = new Set(Object.keys(narration.stateProofs ?? {}));
    const shown = new Set(
        narration.steps.flatMap((step) => listOf(step.states)),
    );
    const problems = [];
    for (const step of narration.steps) {
        for (const id of listOf(step.states)) {
            if (!known.has(id)) {
                problems.push(
                    `${step.id} shows state ${id}, which isn't in state-machine.mmd`,
                );
            }
        }
    }
    for (const id of proven) {
        if (!known.has(id)) {
            problems.push(
                `stateProofs names ${id}, which isn't in state-machine.mmd`,
            );
        }
    }
    for (const { id } of states) {
        if (!shown.has(id) && !proven.has(id)) {
            problems.push(
                `state ${id} is neither shown by a step nor named in stateProofs`,
            );
        }
    }
    return problems;
}

export function reviewDirectly(changedFiles, namedFiles, context) {
    const named = new Set(namedFiles);
    return changedFiles
        .filter((file) =>
            REVIEWED_DIRECTORIES.some((directory) =>
                file.path.startsWith(directory),
            ),
        )
        .filter((file) => !named.has(file.path))
        .sort((left, right) => left.path.localeCompare(right.path))
        .map((file) => ({
            path: file.path,
            deleted: file.deleted,
            url: file.deleted ? null : blobUrl(context, file.path, null),
        }));
}

export function parseChangedFiles(nameStatus) {
    return nameStatus
        .split('\n')
        .filter((line) => line !== '')
        .map((line) => {
            const [status, file] = line.split('\t');
            return { path: file, deleted: status === 'D' };
        });
}

function mergeSteps(input, problems) {
    const chapters = new Map(
        input.chapters.map((chapter) => [chapter.id, chapter]),
    );
    return input.narration.steps.map((step) => {
        const chapter = chapters.get(step.id) ?? {};
        const screenshot = `screens/${step.id}.png`;
        return {
            ...step,
            startMs: chapter.startMs,
            endMs: chapter.endMs,
            screenshot: input.screenshots.includes(`${step.id}.png`)
                ? screenshot
                : null,
            review: {
                code: resolveAll(
                    listOf(step.code),
                    resolveCode,
                    input,
                    problems,
                ),
                tests: resolveAll(
                    listOf(step.tests),
                    resolveTest,
                    input,
                    problems,
                ),
            },
        };
    });
}

function resolveSources(flow, input, problems) {
    const sources = {};
    for (const [id, ref] of flow.sources) {
        const [resolved] = resolveAll([ref], resolveCode, input, problems);
        sources[id] = resolved ?? null;
    }
    return sources;
}

function resolveStateProofs(narration, input, problems) {
    const proofs = {};
    for (const [id, refs] of Object.entries(narration.stateProofs ?? {})) {
        proofs[id] = resolveAll(listOf(refs), resolveTest, input, problems);
    }
    return proofs;
}

function namedFiles(narration, flow) {
    const stepRefs = narration.steps.flatMap((step) => [
        ...listOf(step.code),
        ...listOf(step.tests),
    ]);
    return [...stepRefs, ...flow.sources.values()].map(
        (ref) => ref.split('#')[0],
    );
}

function inputProblems(input) {
    const problems = [];
    // The value isn't echoed: it may hold a token (T14).
    if (!GITHUB_REPO.test(input.repo)) {
        problems.push(
            'the repo URL must be exactly https://github.com/<owner>/<repo>, with no user, token, port or other host',
        );
    }
    if (!/^[0-9a-f]{7,40}$/.test(input.commit)) {
        problems.push(`the commit must be a hex SHA (got "${input.commit}")`);
    }
    return problems;
}

export function buildReviewMap(input) {
    const { narration } = input;
    const flow = parseFlow(input.flowText);
    const states = parseStates(input.stateText);
    const problems = [
        ...inputProblems(input),
        ...stepProblems(narration.steps),
        ...checksProblems(narration),
        ...chapterProblems(narration.steps, input.chapters),
        ...flowProblems(flow, narration.steps),
        ...stateProblems(narration, states),
        ...privacyProblems('the narration', JSON.stringify(narration)),
    ];
    const steps = mergeSteps(input, problems);
    const review = {
        states,
        sources: resolveSources(flow, input, problems),
        stateProofs: resolveStateProofs(narration, input, problems),
        reviewDirectly: reviewDirectly(
            input.changedFiles,
            namedFiles(narration, flow),
            input,
        ),
    };
    if (problems.length > 0) {
        throw new BuildRefusal(problems);
    }
    return {
        ...narration,
        build: input.commit,
        repo: input.repo,
        steps,
        review,
    };
}

export function toVtt(steps) {
    const cues = steps.map(
        (step) =>
            `${step.id}\n${toVttTime(step.startMs)} --> ${toVttTime(step.endMs)}\n${step.id} · ${step.step}`,
    );
    return `WEBVTT\n\n${cues.join('\n\n')}\n`;
}

export function renderPage(template, pageData) {
    if (!template.includes(DATA_PLACEHOLDER)) {
        throw new Error(
            `the page template has no ${DATA_PLACEHOLDER} placeholder`,
        );
    }
    const json = JSON.stringify(pageData).replace(/</g, '\\u003c');
    return template.replace(DATA_PLACEHOLDER, () => json);
}

export function buildWalkthrough(input) {
    const merged = buildReviewMap(input);
    const vtt = toVtt(merged.steps);
    const pageData = {
        ...merged,
        video: input.hasVideo ? 'walkthrough.webm' : null,
        // Inlined too: a page opened as a local file may not fetch chapters.vtt (A1, "works as a local file").
        chapterTrack: vtt,
        diagrams: { flow: input.flowText, states: input.stateText },
    };
    return {
        merged,
        vtt,
        html: renderPage(input.template, pageData),
    };
}

// Reads from the commit, not the working tree, so a symlink, an ignored or an untracked file can't be excerpted.
export function readSourceAt(root, commit) {
    const git = (args) =>
        execFileSync('git', args, {
            cwd: root,
            encoding: 'utf8',
            maxBuffer: 64 * 1024 * 1024,
        });
    return (relativePath) => {
        const entries = git([
            'ls-tree',
            '-z',
            '--end-of-options',
            commit,
            '--',
            relativePath,
        ])
            .split('\0')
            .filter((entry) => entry !== '');
        const [meta, name] = (entries[0] ?? '').split('\t');
        const [mode, type, object] = (meta ?? '').split(' ');
        const regular = mode === '100644' || mode === '100755';
        if (
            entries.length !== 1 ||
            name !== relativePath ||
            type !== 'blob' ||
            !regular
        ) {
            return null;
        }
        return git(['cat-file', 'blob', object]);
    };
}

export function readRecording(recordingDirectory) {
    const chaptersPath = path.join(recordingDirectory, 'chapters.json');
    if (!existsSync(chaptersPath)) {
        throw new BuildRefusal([
            `the recording has no chapters.json (looked in ${recordingDirectory})`,
        ]);
    }
    const screensDirectory = path.join(recordingDirectory, 'screens');
    return {
        chapters: JSON.parse(readFileSync(chaptersPath, 'utf8')),
        hasVideo: existsSync(path.join(recordingDirectory, 'video.webm')),
        screenshots: existsSync(screensDirectory)
            ? readdirSync(screensDirectory).filter((name) =>
                  /^s\d+\.png$/.test(name),
              )
            : [],
    };
}

export function buildFromDisk(options) {
    const recording = readRecording(options.recording);
    const result = buildWalkthrough({
        ...recording,
        narration: JSON.parse(readFileSync(options.narration, 'utf8')),
        flowText: readFileSync(options.flow, 'utf8'),
        stateText: readFileSync(options.states, 'utf8'),
        template: readFileSync(path.join(HERE, 'page.html'), 'utf8'),
        readSource: readSourceAt(options.root, options.commit),
        changedFiles: options.changedFiles,
        repo: options.repo,
        commit: options.commit,
    });
    writeOutputs(options, recording, result);
    return result;
}

function writeOutputs(options, recording, result) {
    const out = options.out;
    mkdirSync(out, { recursive: true });
    writeFileSync(path.join(out, 'index.html'), result.html);
    writeFileSync(path.join(out, 'chapters.vtt'), result.vtt);
    writeFileSync(
        path.join(out, 'narration.json'),
        `${JSON.stringify(result.merged, null, 4)}\n`,
    );
    copyFileSync(options.flow, path.join(out, 'flow.mmd'));
    copyFileSync(options.states, path.join(out, 'state-machine.mmd'));
    if (recording.hasVideo) {
        copyFileSync(
            path.join(options.recording, 'video.webm'),
            path.join(out, 'walkthrough.webm'),
        );
    }
    if (recording.screenshots.length > 0) {
        mkdirSync(path.join(out, 'screens'), { recursive: true });
    }
    for (const name of recording.screenshots) {
        copyFileSync(
            path.join(options.recording, 'screens', name),
            path.join(out, 'screens', name),
        );
    }
}

function parseCli(argv) {
    const text = /** @type {const} */ ({ type: 'string' });
    const { values } = parseArgs({
        args: argv,
        options: {
            root: text,
            narration: text,
            flow: text,
            states: text,
            recording: text,
            out: text,
            commit: text,
            repo: text,
        },
    });
    const missing = ['recording', 'out', 'commit', 'repo'].filter(
        (name) => !values[name],
    );
    if (missing.length > 0) {
        throw new BuildRefusal(missing.map((name) => `--${name} is required`));
    }
    const problems = inputProblems({
        repo: values.repo,
        commit: values.commit,
    });
    if (problems.length > 0) {
        throw new BuildRefusal(problems);
    }
    return {
        root: path.resolve(values.root ?? path.join(HERE, '..', '..')),
        narration: values.narration ?? path.join(HERE, 'narration.json'),
        flow: values.flow ?? path.join(HERE, 'flow.mmd'),
        states: values.states ?? path.join(HERE, 'state-machine.mmd'),
        recording: values.recording,
        out: values.out,
        commit: values.commit,
        repo: values.repo,
    };
}

function changedSinceKit(root, commit) {
    const output = execFileSync(
        'git',
        [
            'diff',
            '--name-status',
            '--no-renames',
            '--end-of-options',
            'kit',
            commit,
        ],
        {
            cwd: root,
            encoding: 'utf8',
        },
    );
    return parseChangedFiles(output);
}

function main(argv) {
    try {
        const options = parseCli(argv);
        const result = buildFromDisk({
            ...options,
            changedFiles: changedSinceKit(options.root, options.commit),
        });
        console.log(
            `walkthrough: built ${result.merged.steps.length} steps into ${options.out}`,
        );
    } catch (error) {
        if (!(error instanceof BuildRefusal)) {
            throw error;
        }
        console.error(`walkthrough: ${error.message}`);
        process.exitCode = 1;
    }
}

if (
    process.argv[1] &&
    import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href
) {
    main(process.argv.slice(2));
}
