# For other extensions

Hooks tells programs what happened. Your extension can offer events of its own, so that administrators and owners find them in the list with a sentence and
an example, and tell them when they happen. Nothing depends on Hooks: without it both calls do nothing.

Copy [share/Hooked.php](../share/Hooked.php) into your extension and put your namespace in place of `__NAMESPACE__`.

You do not need this for what you already write into the activity log of the panel. That reaches everybody who chose "Every event", and its names show up
under "Also seen in the activity log" to be chosen one by one. Offer an event when it is not in the log, or when it deserves a sentence.

## Offering

In `boot()` of your provider:

    Hooked::offer(function (\Hooks\Offers $offers): void {
        $offers->add(
            extension: 'shop',
            name: 'order.paid',
            texts: ['en' => 'An order was paid', 'de' => 'Eine Bestellung wurde bezahlt'], // and the other languages
            example: ['order' => 1042, 'amount' => 4.99, 'currency' => 'EUR'],
            owner: false,
        );
    });

You are called for the list of events and while messages are made, never while something happens.

| What `add()` takes | |
|---|---|
| `extension` | Your id. The event is called `<your id>:<name>`. |
| `name` | Small letters, digits, dots and dashes, a thing and what became of it: `order.paid`. Never change it later: programs wait for it. |
| `texts` | One plain sentence for each language. English at least. |
| `example` | What `about` looks like, with invented values. |
| `owner` | Whether the owner of the server it is about may hear of it too. Leave it at `false` when the event says something only administrators may know. |

## Telling

Right where it happens, also inside a transaction (when that is taken back, nothing was told):

    Hooked::tell('shop:order.paid', $server, ['order' => $order->id, 'amount' => $order->amount, 'currency' => $order->currency]);

Without a server, give `null`. It costs one look into the cache when nobody wants the event, and one row in a table when somebody does.
It never throws, and nothing is sent before your own work is done.

Never put a password, a key, a mail address or an IP address into it. Hooks leaves out what looks like one, but it cannot know everything.
A person belongs into it only as an id or a user name.
