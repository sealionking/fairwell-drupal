# Farewell, Drupal and PHP

Two Decades of Entanglement, One Era's End

When I type the words "Farewell, Drupal and PHP," no one knows how deeply sad I really am. I suppose it's the kind of sorrow that flows upstream like a river.

---

## I. In April, I Still Thought It Was Our Heavy-Duty Pickup

In April, I was still grinding away at a backend system built on DDEV + FrankenPHP + Drupal 11, studying OpenSearch and next-drupal, trying to forge Drupal 11 into our "backend heavy-duty pickup" — building microservices and APIs on top of it. Even the first version of our Gen²AI registered all data and APIs through the Entity system into Drupal 11's unified backend.

But I was wrong.

The era had truly changed.

I felt that if I kept developing this way, it would be like searching for Yu Xuanji and Kathy in a sixty-six-year-old actress — the kind of tech-stack fever dream only programmers have.

I can't say Drupal has completely and utterly declined in the 2026 Vibe IT era, but I feel it's going downhill with supergravity.

---

## II. A Community's Sluggishness

The Drupal community's sluggish response to Vibe Coding is something I cannot tolerate. On something as basic as chatbots and AI integration engineering philosophy, they haven't made any deep, self-disrupting attempts at all.

I truly never expected that in an era where AI can casually vibe all kinds of experiences, Drupal would still be plodding along with their so-called unified experience and component-based development.

The Drupal community's lack of leadership and arrogance toward developers is the root cause of this system's inevitable, accelerated decay and disappearance from the API world.

The PHP Foundation even embraced FrankenPHP — a binary that sutures Caddy and PHP Runtime with Go, enabling Worker-mode persistent-memory processes.

But the Drupal community's indifference to FrankenPHP adaptation is simply outrageous.

Drupal, as a process-driven CMS and web renderer, originally had this design philosophy: a web user makes a request, a process is spun up, and the page request begins. If there's a cache, it's a direct cache hit; without cache, it pulls data, bootstraps PHP and MySQL, generates HTML, returns it through PHP-FPM to the web server — Nginx, Apache, or Caddy — which renders it in the browser.

On the server side, the PHP process is only responsible for generating an HTML string; the JS, CSS, and eternally unchanged Twig templates mixed into that string are handed to the browser for parsing and execution. Then, after all this busyness, the process terminates. Cache what should be cached; for what's not cached, next time it pulls PHP, MySQL, JS, CSS, Twig all over again…

FrankenPHP's clever trick is providing Worker mode — letting PHP applications run as persistent processes. It's no longer purely transaction-driven; applications can reside in memory. The performance improvement from Worker mode is enormous.

Digression: PHP was ruined by PHP 6, but PHP 7 — especially 7.4 — reclaimed the throne, even taking down Facebook's self-built so-called high-performance development platform. Of course, performance is never enough, because we disguise too much information, insert too many trojan horses for telemetry and user behavior surveillance, and too many unspeakable ads and traffic-harvesting demands. PHP 8's performance iteration and community leadership seemed increasingly stable, until FrankenPHP burst onto the scene — though not really; there were other PHP high-performance frameworks earlier.

Anyway, Drupal thinks it's the greatest framework. Sometimes it's hard to tell whether it wants to be an API, a Headless CMS, a CMS, or a Framework.

I'm genuinely puzzled by how, every time a good web framework emerges in the PHP ecosystem, Drupal manages to not see it.

Drupal missed the App era — there were so many Drupal PhoneGap and Drupal Android attempts, yet they clung to their CMS dream — which proves their capacity for self-anesthesia is remarkably strong.

As an API, Drupal has two industry standards of its own: REST API and JSON:API. But for modern web apps and native apps, I'd say they're just so-so.

---

## III. A Website Builder's Standpoint

But I don't want to debate technical issues anymore.

Because I'm just a Website Builder — a class of people the Drupal community has always looked down upon.

The Drupal community's creed is: if you're not a developer, then please hire a team of our community developers and our certified Drupal branding service providers. Don't expect to get everything you need as a Website Builder directly from the community.

On this point, the Drupal community is even worse than WordPress. WordPress at least has all those cheap, trashy themes and modules, all sorts of bizarre functions, where you can always find developers tempting you to spend a few dozen bucks to try out premium features.

The Drupal community simply doesn't do that.

They assume you're the White House or some famous American university that needs a CMS with frontend development customization. You want to find a distribution, theme, or modules to satisfy your odd requirements? Sorry — either hire a freelancer, or code it yourself.

From Drupal 7 to Drupal 8, they destroyed their own great wall. A single Drupal 7 distribution could have over a hundred thousand installations. But I waited years for the Date API module for Drupal 8 to reach a stable release so my distribution could upgrade to D8 — during which I even went back to WordPress 6 for a while.

Then, after I complained about the cross-version upgrade community timeline and maintenance status, they permanently banned an account I'd had for over a decade.

---

## IV. What next-drupal Taught Me

But I must thank next-drupal. It showed me what true Headless CMS, frontend development, and app development look like, and ultimately made me realize: Drupal doesn't even need to be an API anymore.

Pulling pages directly from JSON and Markdown data is far lighter and faster than Drupal's heavy process of SQL-ing data from MySQL, assembling it into JSON:API's full HTML output, and handing it to Next.js for server-side rendering and page construction.

Oh, if I only had 200 pages, it would still be fast. But what about 20,000 pages? The old era's "one full static export build" would have me waiting forever.

Of course, the community has since solved this with Incremental Static Regeneration (ISR), but the Drupal community's sluggishness still leaves me with lingering dread. And what if I need to export:output and then package it as a desktop app? As my divola does.

Though the Drupal community, upon hearing this, would suggest you upgrade your server to 1TB RAM and 256 cores.

While we did implement FrankenPHP's Worker mode, which dramatically improved API data output efficiency — after the磨合 and wrangling of April, May, and June, and our rapid pivot toward AI Vibe Coding and Agentic Express, we could only abandon this "API heavy-duty pickup" by the roadside.

---

## V. Architecturally Decoupled, Protocol-Coupled

We are now thoroughly decoupled.

Not just the decoupling of the backend Headless CMS and API from the frontend.

I don't quite know how to say it, but I can only say this: we have thoroughly decoupled and microserviced our data architecture and code structure.

The iron command I gave my AI engineers: **Architecturally decoupled, protocol-coupled.**

Absolutely no cross-directory reading of other projects' code and files. No frontend or middleware may directly read data sources. Data must be output through the simplest independent APIs to the corresponding apps, and App Router must be used for decoupling.

Now everything is fragmented and piecemeal.

There's no Bootstrap, no unified Developing Experience anymore.

Only one unified Design System — and it's Design System V2.0, oriented toward AI engineers:

`https://github.com/sealionking/divo-web-design-system`

Our principle: human users' information acquisition follows the linear reading of traditional technical documentation — top to bottom, low information density, readers easily get lost. DiVo Web Design System designs each page as a node in a graph:

- **Anchor**: Starting from human needs, three types of reader navigation, reducing cognitive load
- **Flow**: Technical pipeline flow, each step verifiable, increasing information density
- **Depth**: Verification evidence traceable, honest boundaries without exaggeration
- **Capacity**: Capability architecture traceback, bidirectionally connected knowledge graph

Then we developed a fifth layer directly for AI Agents: the Pure Data and Knowledge rapid-retrieval-and-roll layer.

When a crawler or AI Agent visits our website, it doesn't need to parse HTML and DOM at all. It can instantly obtain everything we have through our pre-set interfaces, knowledge graph, and render-free full-system data interfaces. As that song goes — you just keep giving!

Because we don't need to telemetry users, and we don't need to lock down data. If something needs to be locked, we wouldn't publish it to the frontend web app in the first place — we'd lock it at a layer upstream of the Nginx domain config. Oh, and we don't need click counts either; we only need to express our information outward.

This is my design principle: **Information into data, data back into information.** But visitor data is not what I need. I'm not an advertiser, and I don't want to rely on limited visitor data to gild a turd with so-called SEO and GEO improvements. I'm straight-up GAO — where the A stands for Agent, which amusingly happens to be the pinyin for "搞" (to do/make).

You come, you take what you want; you leave, then leave. I only care about our express; I don't care about users' dwell time, clicks, scans, or whatever.

If you want to scan my webpage, I'll just throw all the data into a pot and serve it to your crawler. Your crawler, facing a website where it can get data without parsing DOM, shouldn't need to waste our web rendering compute resources, right?

Please! Once you've got what you came for, hurry back and report.

So I don't care about Drupal anymore, nor about PHP. Although I find FrankenPHP's Worker mode implementation quite sexy, I'm past the age of developing web stuff emotionally.

I'm old. I just want to Vibe Code. I don't want to钻研 those programming techniques anymore.

---

## VI. A Cryogenic Mortuary

So I told my AI chief engineer: I want to do a farewell archive of the work we did based on Drupal, FrankenPHP, and DDEV. Things useful to the community get open-sourced and published to my GitHub account; parts that can't be open-sourced go to private archive directories; and a local copy stays on a USB drive in colddata.

Then, in the brief moment while I personally tolled the death knell for Drupal and PHP, it had already completed the encoffinment:

- **Open-sourced (MIT)**: drupal-decoupled-content-export (node_export_json_md + divoblog_api), drupal-frankenphp-worker (Worker mode docs + PHP 8.5 patches)
- **Private archive**: drupal-cms-2-archive, divo-drupal-cms-customize-archive
- **USB cold backup**: `/usbxijie8t/colddata/drupal-farewell-20260722/` — full history bundle + DB dump + 1.8G site files + FrankenPHP binary + internal docs. Cold backup preserves the complete pre-sanitization history; remote is the clean version, cold backup is the full version — each in its proper place.

I said, no rush, put it all in cold data. What if later we find our current frontend is missing some data and need to look it up? A Gmail account of mine was suspended 10 years ago; when I went to Google last year, they actually restored it. We should maintain this concept of historical data archiving — don't just casually think about deleting this and that. Freeze and archive them; what if there's a need for query or reactivation?

I don't know how others do Vibe Coding, but the AI programmers working for me gradually have to integrate into our work environment according to my data architecture, my work principles, and my fundamental principle of "information into data, computation, data back into information." That day, this philosophy was inscribed into our control room: **Freeze over delete — cleanup ≠ physical annihilation, = freeze to cold data, preserving the possibility of future query and resurrection.**

So really, we just prepared a cryogenic mortuary for all our Drupal history. I think if we truly wanted to cremate them, it'd take another one-or-two-three-four-five years. Or find a 1TB old hard drive and let it lie in state permanently.

Consider it my final thanks to Drupal for leading me into the realms of Website Building and Computing Architecture.

---

## VII. Coda

2000: Registered my first email account.

2001: Started learning to build websites. Back then PHP still went by its birth name — Personal Homepage Tools.

2005: Entered Drupal Website Building.

Two decades of entanglement, one era's end.

It's time for me to go.

**Goodbye, my Drupal fellows!**

---

## Archived Modules

| Module | Description |
|--------|-------------|
| [drupal-site-toolkit](./drupal-site-toolkit) | Site toolkit utilities |
| [drupal-ragflow-auth](./drupal-ragflow-auth) | RAGFlow authentication integration |
| [drupal-pgvector-search](./drupal-pgvector-search) | PostgreSQL pgvector search integration |
| [drupal-ai-llm-providers](./drupal-ai-llm-providers) | AI/LLM provider integrations |
| [drupal-frankenphp-worker](./drupal-frankenphp-worker) | FrankenPHP worker support |
| [drupal-decoupled-content-export](./drupal-decoupled-content-export) | Decoupled content export |

Each module lives in its own directory, preserving original git history via subtree merge.

---

> *Freeze over delete. Archive over annihilate. For the possibility of future query and resurrection.*
