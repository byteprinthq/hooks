# Hooks

Signed messages to an address of your own for everything that happens on your Pterodactyl panel, and an honest address that says whether everything is well.

Made by [Zrzur](https://zrzur.com/), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The addresses of a panel, each with its state](art/page.webp)

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/hooks/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/hooks

## What you get

- **An address and a choice:** give the https address of your shop, your bot or your monitoring program and pick what it should hear of. For every event it gets one message as JSON.
- **161 events, each of them seen:** servers, power, backups, files, databases, schedules, helpers, sign-ins, nodes, eggs, extensions. A searchable list has a plain
  sentence and a real example of each. A test makes every single one happen on a real panel and looks whether the message arrives.
- **Signed messages:** HMAC with SHA-256 over time and body. Examples of the check in PHP, Node, Python and Go, which our tests run as they stand here.
- **Delivery that does not give up at once:** the queue sends it, a failure is tried again with growing pauses for a day, and an address that is dead for days is switched off and its owner told.
- **A history:** what was sent, what came back, how long it took. Send it again, or send a trial message.
- **For owners of servers too,** if the administrator allows it: only their own server.
- **Is everything well:** one address for uptime programs that really checks the database, cache, scheduler, queue, disk and every node.
- **A channel on Zrzur** as a ready form: short messages people can read.
- **Seven languages:** English, Arabic (from right to left), German, French, Spanish, Russian, Chinese.

## Hooks or Alerts

Both send something when something happens, and neither does the work of the other.

- **[Alerts](https://github.com/bloxent/alerts) is for people.** It watches the state of a server: it crashed, it is full, its node is silent. It says so in words, by mail or in a chat, and is quiet at night.
- **Hooks is for programs.** It passes on what the panel records: who did what, when, to which server. It does not watch whether a server runs, does not know a crash, and has no event for a node that went silent.

So a message "your server is down" comes from Alerts and never from Hooks. A shop that wants to know that a server was installed asks Hooks and never Alerts. Whether the panel itself
and its nodes are well is a question a program asks, so that address is here; whoever wants to be told about it as a person uses an uptime program or Alerts. You can have both, and nothing comes twice.

## Every feature in pictures

### Add an address

A name, the address, and which events. For the whole panel you can choose some servers. IP addresses are left out unless you switch them on.

![A new address with its events](art/new.webp)

### Read what each event says

Search in plain words. Open an event and see the message your program will get, as our test received it.

![The list of events with one example open](art/events.webp)

### See whether it arrives

Every message with its answer and how long it took. The filter shows only what did not arrive.

![The history of one address](art/history.webp)

### Open one message

What was sent, what came back as plain text, and a button to send it again with the same id.

![One message with its body and the answer](art/message.webp)

### Send a trial

It goes through the same queue as all others, and you see the answer at once.

![A trial message that arrived](art/trial.webp)

### Change the key without a gap

For seven days the new and the old key sign side by side. End the old one when your program knows the new one.

![Two keys at the same time](art/key.webp)

### Copy the check for your program

PHP, Node, Python or Go: a complete receiver, with what every header means.

![The receiver for Node](art/verify.webp)

### Ask whether everything is well

Off at first. Decide whether everybody gets one word or only the holder of the key gets an answer. Below it stands what this address does not see.

![The address for uptime programs and how it looks now](art/well.webp)

### See what owners send

For administrators: where addresses of owners lead, never the whole address, and a way to take one away.

![Addresses of server owners](art/others.webp)

### Let owners have their own

![The page of one server](art/server.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The page on a phone">

## The message

    POST /hooks HTTP/1.1
    Content-Type: application/json
    X-Hooks-Id: 0199b1c4-6f0a-7c3e-9d52-3b8e61f0a7d4
    X-Hooks-Kind: server:backup.complete
    X-Hooks-Try: 1
    X-Hooks-Time: 1798207330
    X-Hooks-Signature: sha256=5b0e...

    {"version":1,"id":"0199b1c4-6f0a-7c3e-9d52-3b8e61f0a7d4","kind":"server:backup.complete","time":"2026-12-25T14:02:10.000Z","number":42,"missed":0,"test":false,
     "who":null,"server":{"id":"...","name":"Survival",...},"about":{"name":"Nightly"},"panel":"https://panel.example.com"}

| | |
|---|---|
| `version` | 1. New fields may be added to version 1; what is there keeps its meaning. |
| `id` | The same whenever this message is sent again to you. |
| `kind` | The name of the event. |
| `time` | When it happened, not when it was sent. |
| `number` | Counts up by one for this address, in the order the messages were made. |
| `missed` | How many events right before this one were left out, because too many were waiting. |
| `who` | Who did it: id and user name, whether it was an administrator, whether with an API key. `null` when it was the panel or a machine. |
| `server` | The server it is about, or `null`. |
| `about` | What belongs to this event. The list shows it for each. `subject` names the kind and the number of a node, egg or mount as the API of the panel knows it. `hidden` says that a value was left out because it looks like a secret. |

**The signature** is the HMAC with SHA-256 of `X-Hooks-Time`, a dot, and the body exactly as it came, with the key you saw once. While you change the key there are two, with a comma
between them; one that fits is enough. Refuse what is older than five minutes, or somebody who caught a message could send it again. Whole receivers:
[PHP](docs/verify/receive.php), [Node](docs/verify/receive.mjs), [Python](docs/verify/receive.py), [Go](docs/verify/receive.go).

**What is never in it:** passwords, keys, e-mail addresses, whole console commands (only the first word), the way of a web address behind its name, and startup values whose name or look says that
they are secret. For the panel's own events only what is on a list of ours goes out, so something new in a later panel stays inside until somebody looked at it. IP addresses go out only when you
switch that on; owners then get only their own.
**What can be in it:** names people gave. Whoever names a file or a backup after their password sends it along.

## How it is delivered

- **Never in the way.** While somebody does something, Hooks only notes it. The queue makes the messages and sends them. If Hooks fails, what people do goes on; a test takes its table away to see that.
- **At least once, not exactly once.** When your answer is lost on the way, the message comes again with the same id. Remember the ids for a day.
- **Usually in order.** One address gets one message after the other, in the order it happened. One that failed comes after those behind it; `time` and `number` tell where it belongs. What a machine reports
  about SFTP comes up to a minute late, because machines hand it in once a minute.
- **Again after** 10 seconds, 30 seconds, 2, 10, 30 minutes, 1 hour, then every 2 hours, for 24 hours (you can change that). `Retry-After` is respected.
- **Your answer:** any number from 200 to 299 within 8 seconds. Everything else counts as not arrived. 410 says that the address is gone and switches it off at once. Forwarding (301, 302 ...) is not followed.
- **Dead addresses:** after 3 days without one success and at least ten failures it is switched off, and the person who saved it last gets an e-mail.
- **Nobody holds up the others.** Every address has its own lane, up to 20 at the same time. One that fails rests, longer every time. The names of all addresses are asked for together and only for three
  seconds, with a lookup of our own, because the one of PHP cannot be cut short; whoever has a dead name service fails alone.
- **A flood** is not kept: at most 1000 messages wait for one address, 120 go out in a minute. What is above is counted, and the next message says how many are missing.

## Where it does not go

Only https and port 443, unless the administrator allows more. Private and special networks are closed in every way of writing them, also IPv6, addresses of cloud machines about themselves, and IPv4 wrapped
into IPv6. The name is asked for before every message, every address it leads to has to be public, and the connection goes to exactly the one that was looked at, so a name that leads inside later
finds a closed door. An administrator can name an address inside on purpose; owners never can. What a receiver answers is cut after 1000 bytes and shown as plain text.

## Is everything well

| Address | Answer |
|---|---|
| `/extensions/hooks/up` | `ok` as long as the panel can start. It checks nothing else. Always on. |
| `/extensions/hooks/health` | Off at first. `ok` with 200, or `trouble` with 503. |
| `/extensions/hooks/health/<key>` | The same with every part, as JSON. The key can also stand in the header `Authorization: Bearer <key>` or `X-Hooks-Key`. |

It writes to the database and the cache and reads it back, looks whether the scheduler and the queue gave a sign of life in the last minutes (3 and 5), whether the disk has room and can be written to, and asks
every node with its key. Every part has a time limit (2 seconds, nodes 4). One look serves everybody for 10 seconds, so nobody can load the panel with it. The answer with the key names your nodes, but no addresses.

**Everything but 200 has to count as trouble in your program.** When the database or the cache is gone altogether, the panel itself cannot start: it reads its settings and the list of its extensions there. Then
nobody asks Hooks any more, and an error comes, or no answer at all for a long time, from both addresses. The same goes for a cache that is full and takes nothing: the panel writes to it at every start. Set a time limit of 20 seconds. A database that is there but takes nothing, because it is
full or read-only, is named by Hooks.

**Look for the word, not only for the number.** When Hooks is switched off or removed, the panel answers 200 with its own page at every unknown address, so at ours too. Let your program check that the answer is
`ok`, or with the key that `"status":"ok"` is in it.

**What it does not see:** whether people reach the panel from outside; whether a game server runs; whether work in the queue
succeeds; whether a node is full.

## With other extensions

Whatever another extension writes into the activity log of the panel reaches everybody who chose "Every event", and can be chosen by its name. An extension can also offer events with a sentence and an example:
[docs/for-extensions.md](docs/for-extensions.md).

With [Plans](https://github.com/bloxent/plans) you decide for which servers owners have addresses, and how many. Without Plans nothing changes.

## Settings

Whether owners may have addresses (off at first) and how many, messages in a minute, how long is tried, when a dead address is switched off, how long the history is kept, http, more ports, addresses
inside, and what counts for "Is everything well". A helper needs the right "Hooks" and the panel's own right to read the activity.

## What leaves your panel

The messages, to the addresses people entered, and an e-mail through the panel's mail settings when an address is switched off. Whoever runs a receiver sees the IP address of your panel. Nothing goes to us.

## Weight

Measured on a busy test server, CPU time on one core, with the addresses resting so that only our part counts. All of it happens in the queue and once in a minute, except the second column.

| Addresses | When something happens, together with the panel's own entry | In a minute with nothing new | Sorting 100 events that all of them get |
|---|---|---|---|
| none | 2.5 ms, 1 question to the database | 5 ms, 1 question | nothing is sorted |
| 1 | 5.0 ms, 1 question | 8.3 ms, 6 questions | 0.2 s |
| 10 | 3.7 ms, 1 question | 6.2 ms, 6 questions | 0.3 s |
| 100 | 3.0 ms, 1 question | 4.5 ms, 6 questions | 1.9 s (10,000 messages) |

The one question is the panel's own entry; Hooks adds none to it, only one when an administrator creates an account. The differences between the rows of the first two columns are scatter, not the number of addresses. A whole answer of the panel, started
from cold, took 630 to 820 ms without Hooks and with it, with 0 to 100 addresses: more scatter than anything Hooks could add. Each message takes one request to its receiver, up to 20 at a time.

## Limits

- Hooks tells what the panel records. The panel does not record a crash, a player who joined, or a server that stopped by itself.
- Starting and stopping by a schedule is one event, "a schedule ran", because the panel records it that way.
- At most 1000 messages wait for one address, and the panel has one worker for its queue. That means that very busy panels should give the queue a second worker.
- Changes in the settings of the panel are not among the events, except those of themes: the panel does not record them.
- Names are asked for at the name service of the panel's machine. `/etc/hosts` and search domains are not used, and neither are answers too long for UDP.
- The receivers in PHP, Node, Python and Go refuse a message that is older than five minutes, but take the same message twice within them. Where that matters, remember the ids that have come.
- The addresses of a suspended server go on getting messages.
- When you change `APP_KEY` of the panel, make the keys of all addresses anew.

## Not tried

- Receivers outside: all receivers in the tests were our own. No real Zrzur channel got a message, only a receiver that takes the same form.
- The e-mail about an address that was switched off was written by the panel, but no real mail service carried it.
- Several real machines: a finished move to another machine, a failed installation, a failed backup, a failed restore and a refused sign-in to the files were reported to the panel the way the machine does it, not made to happen on one.
- More than one queue worker over a long time, and a panel with thousands of servers.
- The receiver in Go was read, not run.
- A screen reader, and browsers other than Chromium.

## Remove it

    blx remove hooks

The addresses, the history and the state of the health address are deleted, and nothing is sent any more. Take the health address out of your uptime program: from then on the panel answers there with its own page and 200.

When you switched Hooks off first, the panel does not tell it that it is being removed. Then its tables stay: switch it on again before you remove it, or delete by hand the tables that begin
with `hookx_`, and in `migrations` the row that ends in `create_hookx_tables`. Switched off, Hooks sends nothing and keeps everything; what happens meanwhile is not told later.

## Build it yourself

    blx dev

Tests need a panel of their own with a real Wings, never one that people use: `bash tests/up.sh <stack>`, `bash tests/run.sh <stack>`, `bash tests/down.sh <stack>`. The receivers are containers in a closed network; nothing goes out.

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
