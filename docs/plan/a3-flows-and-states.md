# A3: Flows and state machines

Stage A, step 3: how the system moves, drawn before it's built. Every diagram below is Mermaid, so GitHub
renders it in place. The rules behind each diagram are in [A1](a1-requirements.md), the screens in
[A2](a2-ux-ui-design.md).

| # | Diagram | Answers |
|---|---|---|
| D1 | System context | What talks to what |
| D2 | Adding domains, end to end | What happens between pressing Add and seeing a result |
| D3 | **State machine: a watched domain** | Every state a row can be in, and what moves it |
| D4 | **State machine: a check job** | What the queue does with each lookup |
| D5 | Paste validation | How a paste becomes rows or errors |
| D6 | Lookup outcome | How a registry answer becomes a result |
| D7 | Health | How a stored result becomes the badge |
| D8 | **State machine: the page** | What the browser shows while it waits, selects and removes |
| D9 | The walkthrough's flow | The diagram beside the walkthrough video, synced to its chapters |

## D1: System context

```mermaid
flowchart LR
  user(["Browser"]) -- "HTTP on localhost, HTTPS in production" --> web["Web app<br/>Laravel"]
  web <--> db[("SQLite<br/>users, watched domains,<br/>jobs, cache, sessions")]
  worker["Worker<br/>queue:work"] <--> db
  worker -- "dns.json, cached 24 h" --> iana["IANA RDAP bootstrap"]
  worker -- "GET domain/name" --> reg["Registry RDAP servers<br/>allow-listed: Verisign, PIR"]
```

The browser never talks to a registry, and the web app never waits for one: only the worker makes outbound
requests, and only to allow-listed hosts (T6).

## D2: Adding domains, end to end

```mermaid
sequenceDiagram
  autonumber
  actor U as User
  participant P as Watchlist page
  participant C as WatchlistController
  participant R as AddDomainsRequest
  participant A as AddDomainsToWatchlist
  participant D as Database
  participant W as Worker job
  participant G as Bootstrap and registry
  U->>P: Paste domains, press Add
  P->>C: POST /watchlist with CSRF token, throttled
  C->>R: Validate
  R->>R: Size, then parse, then entry count, then list total
  alt Whole paste rejected
    R-->>P: Redirect back with paste error, nothing added
  else Accepted
    C->>A: Handle the parsed list for this user
    A->>D: In one transaction, insert new rows with check_queued_at set
    A->>W: Queue one job per row, after the commit
    C-->>P: Redirect with the summary flashed
    P->>P: Rows show Checking and polling starts every 2 s
    W->>D: Reload the row by id
    W->>G: Within 20 lookups a minute, find the server and GET the domain
    G-->>W: 200, 404 or an error
    W->>D: Record the outcome and clear check_queued_at
    P->>C: GET /watchlist, domains only
    C-->>P: Rows with derived health, sorted by expiry
    P->>P: Polling stops when nothing is checking
  end
```

## D3: State machine, a watched domain

```mermaid
stateDiagram-v2
  state "Queued" as Queued
  state "Looking up" as LookingUp
  state "Not registered" as NotRegistered
  state "Unknown" as Unknown
  state Registered {
    state "OK" as Ok
    state "Expiring soon" as ExpiringSoon
    state "Expired" as Expired
    state "In redemption" as InRedemption
    [*] --> Ok : more than 30 days left
    [*] --> ExpiringSoon : 30 days or fewer
    [*] --> Expired : date passed
    [*] --> InRedemption : status says redemption or pending delete
    Ok --> ExpiringSoon : time passes
    ExpiringSoon --> Expired : time passes
  }
  [*] --> Queued : added from a paste
  Queued --> Queued : rate limit reached, job waits
  Queued --> LookingUp : worker takes the job
  LookingUp --> Registered : 200 and the answer is accepted
  LookingUp --> NotRegistered : 404
  LookingUp --> Unknown : 429, 3xx, 5xx, timeout or a bad answer
  Queued --> Unknown : the queue gives up
  Registered --> Queued : refresh
  NotRegistered --> Queued : refresh
  Unknown --> Queued : refresh
  Registered --> [*] : removed
  NotRegistered --> [*] : removed
  Unknown --> [*] : removed
  Queued --> [*] : removed, the job finds no row
```

| State | Stored as | Badge | Leaves when |
|---|---|---|---|
| Queued (never checked) | `last_outcome` null, `check_queued_at` set | Checking… | the worker takes the job |
| Queued (refresh) | previous result, `check_queued_at` set | previous badge + Checking… | the worker takes the job |
| Looking up | as Queued; the browser can't tell them apart | as Queued | the registry answers or times out |
| Registered: OK / Expiring soon / Expired | `last_outcome` registered + `expires_at` | OK / Expiring soon / Expired | **time passes, with no lookup**: the sub-state is derived from the stored date and today |
| Registered: In redemption | `statuses` contains `redemption period` or `pending delete` | Expired (in redemption) | a refresh shows a new status |
| Registered, no expiry date | `last_outcome` registered, `expires_at` null | Unknown ("No expiry date published by the registry") | a refresh |
| Not registered | `last_outcome` not_registered | Not registered | a refresh |
| Unknown | `last_outcome` failed + `last_failure`; earlier good data kept | Unknown + reason | a refresh |

Refresh is Should 1; without it, a row leaves a settled state only by being removed.

## D4: State machine, a check job

```mermaid
stateDiagram-v2
  state "Waiting" as Waiting
  state "Rate limited" as RateLimited
  state "Running" as Running
  state "Skipped" as Skipped
  state "Recorded" as Recorded
  state "Failed" as Failed
  [*] --> Waiting : dispatched after the commit
  Waiting --> RateLimited : over 20 lookups a minute
  RateLimited --> Waiting : released with a delay
  Waiting --> Running : a worker reserves it
  Running --> Skipped : the row was removed
  Running --> Recorded : outcome saved, check_queued_at cleared
  Running --> Failed : crash or 30 s timeout
  Waiting --> Failed : retryUntil passed, 10 minutes
  Failed --> Recorded : failed() records CheckDidNotFinish
  Skipped --> [*]
  Recorded --> [*]
```

- **Unique per row:** while a job for a row is Waiting or Running, a second dispatch for the same row is
  dropped.
- **Why `retryUntil` and not `$tries`:** each RateLimited release counts as an attempt, so a fixed number of
  tries would fail jobs that were only waiting their turn.
- **A lookup failure is a Recorded outcome,** not a Failed job: the registry answered badly, and the row says
  so. Failed is for the job itself breaking.

## D5: Paste validation

```mermaid
flowchart TD
  in(["Pasted text"]) --> c1{"5,000 characters or fewer?"}
  c1 -- no --> rej["Whole paste rejected<br/>nothing added"]
  c1 -- yes --> split["Split on spaces, tabs, new lines,<br/>commas and semicolons"]
  split --> c2{"50 entries or fewer?"}
  c2 -- no --> rej
  c2 -- yes --> each["Check each entry"]
  each --> e1{"ASCII only?"}
  e1 -- no --> bad["Rejected with its reason"]
  e1 -- yes --> e2["Lowercase, ASCII only"]
  e2 --> e3{"URL, subdomain, empty part,<br/>bad characters, too long,<br/>missing or unsupported extension?"}
  e3 -- yes --> bad
  e3 -- no --> ok["Valid name"]
  ok --> dedupe["Collapse duplicates"]
  dedupe --> c3{"List stays at 200 or fewer?"}
  c3 -- no --> rej
  c3 -- yes --> save["Add new names, queue their checks,<br/>count those already listed"]
  bad --> sum["Summary"]
  save --> sum
```

The order matters: size before parsing (T9), ASCII before lowercasing (T8), and the 200 check only after
duplicates and existing names are known.

## D6: Lookup outcome

```mermaid
flowchart TD
  s(["Look up name.ext"]) --> b{"Bootstrap file loaded<br/>and well formed?"}
  b -- no --> f1["Unknown: no lookup server"]
  b -- yes --> u{"URL is https, no user or port,<br/>host on the allow-list?"}
  u -- no --> f1
  u -- yes --> h["GET base/domain/name<br/>3 s connect, 5 s total, no redirects"]
  h -- "timeout or connection error" --> f2["Unknown: no answer"]
  h -- "404" --> nr["Not registered"]
  h -- "429" --> f3["Unknown: rate limited"]
  h -- "3xx, 5xx, other" --> f4["Unknown: registry error"]
  h -- "200" --> sz{"Body 256 KB or less?"}
  sz -- no --> f5["Unknown: answer too large"]
  sz -- yes --> p{"Domain object, same name,<br/>valid dates?"}
  p -- no --> f6["Unknown: unexpected answer"]
  p -- yes --> reg["Registered, record sanitised"]
```

## D7: Health

```mermaid
flowchart TD
  start(["Stored result and today"]) --> q1{"Ever checked?"}
  q1 -- no --> pending["Checking…"]
  q1 -- yes --> q2{"Last lookup failed?"}
  q2 -- yes --> unknown1["Unknown, with the reason"]
  q2 -- no --> q3{"Registered?"}
  q3 -- no --> notreg["Not registered"]
  q3 -- yes --> q4{"Status: redemption period<br/>or pending delete?"}
  q4 -- yes --> red["Expired (in redemption)"]
  q4 -- no --> q5{"Expiry date published?"}
  q5 -- no --> unknown2["Unknown: no expiry date"]
  q5 -- yes --> q6{"Whole days left, UTC"}
  q6 -- "below 0" --> expired["Expired"]
  q6 -- "0 to 30" --> soon["Expiring soon"]
  q6 -- "over 30" --> ok["OK"]
```

## D8: State machine, the page

Four parts of the page, each with its own states. The paste form lives in the add sheet: it's Idle each time
the sheet opens, and the sheet closes itself only when an add leaves nothing to fix (every entry added or
already listed), showing the summary on the page. A summary with invalid entries, a paste error or a rate limit
keeps it open.

```mermaid
stateDiagram-v2
  state AddSheet {
    state "Closed" as AClosed
    state "Open" as AOpen
    [*] --> AClosed
    AClosed --> AOpen : Add domains
    AOpen --> AClosed : Esc, Close, or a click outside
    AOpen --> AClosed : add with nothing left to fix
  }
  state PasteForm {
    state "Idle" as FIdle
    state "Submitting" as FSubmitting
    state "Rate limited" as FLimited
    [*] --> FIdle
    FIdle --> FSubmitting : Add
    FSubmitting --> FIdle : summary or paste error shown
    FSubmitting --> FLimited : too many requests
    FLimited --> FSubmitting : Add again
  }
  state Polling {
    state "Off" as POff
    state "On, every 2 s" as POn
    [*] --> POff
    POff --> POn : any row checking
    POn --> POff : no row checking
  }
  state Selection {
    state "None" as SNone
    state "Some" as SSome
    state "All" as SAll
    state "Confirming" as SConfirm
    state "Removing" as SRemoving
    [*] --> SNone
    SNone --> SSome : tick a row
    SNone --> SAll : select all
    SSome --> SAll : select all
    SAll --> SNone : clear all
    SSome --> SNone : untick the last
    SSome --> SConfirm : Remove selected
    SAll --> SConfirm : Remove selected
    SConfirm --> SSome : Cancel
    SConfirm --> SRemoving : Remove
    SRemoving --> SNone : removed message shown
    SRemoving --> SSome : too many requests, ticks kept, message above the card
  }
```

## D9: The walkthrough's flow

This becomes `docs/walkthrough/flow.mmd`, the diagram beside the video. Box ids `s1`–`s11` are the narration's
step ids below: the page highlights the box for the chapter playing now. Dashed boxes are paths the run didn't
take; each has a `%% source` line naming the code that decides it, as `path#symbol`. The builder finds the
symbol's line in the code it builds from, so the links can't drift. On its own tab beside it, the page shows D3,
the watched-domain state machine, as `state-machine.mmd`.

```mermaid
flowchart TD
  %% source x_paste_err: app/Http/Requests/AddDomainsRequest.php#after
  %% source x_gave_up: app/Jobs/CheckWatchedDomain.php#failed
  %% source x_cancel: resources/js/components/watchlist/remove-dialog.tsx#RemoveDialog
  %% source x_other: app/Http/Controllers/WatchlistController.php#destroy
  s1["Log in"] --> s2["Tour: the empty watchlist"]
  s2 --> s3["Paste a mixed list"]
  s3 --> d1{"Within the limits?"}
  d1 -- "yes, this run" --> s4["Summary and reasons"]
  d1 -. "no" .-> x_paste_err["Nothing added, paste error"]:::alt
  s4 --> s5["Rows: Checking…"]
  s5 --> d2{"Registry answer"}
  d2 -- "200, 404, errors" --> s6["Statuses filled in"]
  d2 -. "queue gives up" .-> x_gave_up["Unknown: check didn't finish"]:::alt
  s6 --> s7["Most urgent first"]
  s7 --> s8["Script pasted as text"]
  s8 --> s9["Remove two, confirmed"]
  s9 -. "Cancel" .-> x_cancel["Nothing removed"]:::alt
  s9 --> s10["Too many requests"]
  s10 --> s11["Another user: empty list"]
  s11 -. "forged remove request" .-> x_other["Ignored, nothing removed"]:::alt
  classDef alt stroke-dasharray: 5 5
```

### The walkthrough script

The narration the recording follows, written now so the explanations come from the design, then **checked
against the video in Phase 4** and corrected wherever the run showed something different. The tour logs in as
`e2e-1@example.com`; s11 switches to `e2e-2@example.com`. Every name comes from the fake registry.

| Id | Step | What it shows, and the explanation drafted for it | D3 states | Code |
|---|---|---|---|---|
| s1 | Log in | The starter kit's login. After signing in, the home page is the watchlist. | — | `routes/web.php` |
| s2 | Tour: the empty watchlist | What the page is for, then one card per control, each ringed in amber: the **paste box** (spaces, commas or new lines; up to 50 at a time); **Add domains** (checks the paste, adds the valid names, queues a check for each); **Select all** and **Remove selected** (disabled until something is ticked; removing asks first). | — | `resources/js/pages/watchlist/index.tsx` |
| s3 | Paste a mixed list | The eight fake names, one duplicate, and four invalid entries: `www.foo.com`, `shop..com`, `https://x.com`, `bücher.com`. | — | `app/Http/Requests/AddDomainsRequest.php#rules`, `app/Watchlist/DomainListParser.php#parse` |
| s4 | Summary and reasons | "Added 8." and each invalid entry with its reason from the copy deck. The duplicate is collapsed. The four invalid entries are back in the box. | — | `app/Watchlist/DomainName.php#tryFromInput`, `app/Actions/AddDomainsToWatchlist.php` |
| s5 | Rows: Checking… | Every new row shows Checking…; the page polls every 2 s. Behind it, one job per row waits its turn under the 20-a-minute limit. | `Queued` | `app/Jobs/CheckWatchedDomain.php#middleware`, `resources/js/pages/watchlist/index.tsx` |
| s6 | Statuses filled in | Each row lands in its state from D3: OK; Expired; Expired (in redemption) despite its 2099 date; Not registered; and Unknown four ways (rate limited, registry error, a redirect that wasn't followed, an answer for the wrong name). | `Ok`, `Expired`, `InRedemption`, `NotRegistered`, `Unknown` | `app/Jobs/CheckWatchedDomain.php#handle`, `app/Rdap/RdapClient.php`, `app/Watchlist/HealthClassifier.php#classify` |
| s7 | Most urgent first | The order from A1: in redemption, then expired, then by date, then the rows with no date, then not registered. | — | `app/Watchlist/ExpiryOrder.php#sort` |
| s8 | Script pasted as text | `ok-e2e-test.com <img/src/onerror=window.__xss=1>.com` reports "1 already on your list" and lists the script as one invalid entry, shown as text. Nothing runs. | — | `app/Watchlist/DomainName.php#tryFromInput`, `app/Http/Middleware/SecurityHeaders.php#handle` |
| s9 | Remove two, confirmed | Tick two rows, Remove selected, the confirmation, "Removed 2 domains." | — | `resources/js/components/watchlist/remove-dialog.tsx#RemoveDialog`, `app/Http/Controllers/WatchlistController.php#destroy` |
| s10 | Too many requests | Rapid submissions: the 11th write in a minute shows "Too many requests. Try again in N seconds." | — | `app/Providers/AppServiceProvider.php#boot`, `bootstrap/app.php` |
| s11 | Another user: empty list | Log in as a second user: an empty watchlist. Lists are private. | — | `app/Http/Controllers/WatchlistController.php#index`, `app/Http/Presenters/WatchlistPresenter.php` |

Phase 4 corrected the explanations, tour cards and code in `e2e/walkthrough/narration.json` to the recorded run
(adding moved into the side sheet, so its controls are ringed in s3; s9 also empties the list with Select all);
that file, not this draft, is what the page shows.

**What to check** (the closing card on the page): every row ends in the state D3 predicts; nothing invalid was
added; the script never ran; the removal asked first; the rate limit held; the second user saw nothing.

### Narration format

`e2e/walkthrough/narration.json`, created in Phase 2 from the table above and frozen; the builder merges in
the recorded timings.

```json
{
  "title": "Domain Watchlist: a guided run",
  "kind": "walkthrough",
  "build": "filled in by the builder: the commit",
  "purpose": "Keep a private list of domains and see, most urgent first, which ones need attention.",
  "steps": [
    {
      "id": "s2",
      "step": "Tour: the empty watchlist",
      "explain": "What the page is for, in one or two sentences.",
      "tour": [
        { "control": "Paste box", "testId": "paste-input", "explain": "What it does and its limits." }
      ],
      "states": ["Queued"],
      "code": ["resources/js/pages/watchlist/index.tsx"],
      "tests": ["tests/Feature/Watchlist/WatchlistPageTest.php"],
      "startMs": 0,
      "endMs": 0,
      "screenshot": "screens/s2.png"
    }
  ],
  "stateProofs": {
    "LookingUp": ["tests/Feature/Jobs/CheckWatchedDomainTest.php"],
    "ExpiringSoon": ["tests/Unit/Watchlist/HealthClassifierTest.php"]
  },
  "checks": ["Every row ends in the state D3 predicts."]
}
```

`startMs`, `endMs` and `screenshot` come from the recording (`chapters.json`). `states` are D3's state ids
(`Queued`, `LookingUp`, `Ok`, `ExpiringSoon`, `Expired`, `InRedemption`, `NotRegistered`, `Unknown`). `code`
is the code that does what the step shows, as `path` or `path#symbol`, written in Phase 2 from the table above.
`tests` and `stateProofs` are filled in during Phase 4 from the tracks' review briefs, once the tests exist.

The builder refuses to build if a step has no explanation, no code or no tests; if the ids aren't `s1`…`sN` in
order; if `flow.mmd` uses an `s` id with no step; if a dashed box has no `%% source` line; if a code entry,
`%% source` line, test or state proof names a file that doesn't exist or a symbol that isn't defined there; or
if a D3 state is neither shown by a step nor named in `stateProofs`.

## Review gate

**[you]** Before the clock starts: render each diagram (GitHub's preview or mermaid.live) and check that every
state in D3 and D4 has a way in and a way out, that D5–D7 match the rules in A1, and that the walkthrough script
covers every user story, and that every D3 state is either shown by a step or is one of the two left to tests
(Looking up, Expiring soon).
