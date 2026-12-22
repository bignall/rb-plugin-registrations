# RB Plugin Registrations

A site plugin for rbcreativesolutions.net. It receives the free registrations sent by the plugins'
support box (wp-foundation `Support` with `RemoteRegistrationHandler`) and adds them to FluentCRM.

Endpoint: `POST https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register`

## What happens to a registration

Registering means agreeing to occasional emails about the plugins (the form says so). The
marketing box asks for more: regular tips and news.

| Who | FluentCRM result |
| --- | --- |
| New contact | Status **pending**, tags `Plugin registered` and `Plugin: {slug}`, plus `Plugin news requested` if they ticked the box. Double opt-in email sent. On no list yet. |
| Existing **transactional** or **unsubscribed** | Same tags, moved to **pending**, double opt-in email sent. |
| Existing **pending** | Same tags, double opt-in email sent again. |
| Existing **subscribed** | Tags added and lists joined straight away. Status and names unchanged. No confirmation email. |
| Existing **bounced**, **complained** or **spammed** | Tags added. Status left alone. No email, no lists. |

When a contact with the `Plugin registered` tag becomes **subscribed** (by confirming), the plugin
adds them to the `Plugin registered` list, and to `Plugin news` if they have the
`Plugin news requested` tag. Joining a list is what starts that list's email sequence.

The endpoint is public, so it only accepts plugins on its list (filter `rbpr_allowed_plugins`) and
limits each sending site to 20 requests an hour and each email address to 5 a day. Only a JSON
`true` counts as marketing consent.

## Newsletter sign-ups from other sites

`POST /wp-json/rb-registrations/v1/signup` with JSON `email`, `name`, `site`, `marketing` and
`newsletter`. It adds the person to the site's list and tag (`SignupEndpoint::sites()`, filter
`rbpr_signup_sites`), plus the marketing list if `marketing` is `true`. Send `newsletter: false` with
`marketing: true` to join only the marketing list. It answers `{"status": "..."}`:

- `pending`: new, or not confirmed yet. FluentCRM sends the double opt-in email.
- `confirmed`: already subscribed through another list. No email; the site shows its "you're confirmed" message.
- `blocked`: bounced, complained or spam. Nothing changed.

The site calls it from its server, so all its visitors share one address: 60 an hour per server, 5 a day per email.

## The tipworld.org digest form

It posts from the visitor's browser to the FluentCRM webhook "TipWorld footer signup". The webhook's reply
says `pending` or `subscribed`; `WebhookReply` lets tipworld.org's pages read it, so already confirmed
people go to `/digest-confirmed/` instead of being told to check their inbox.

After someone confirms, FluentCRM redirects them to the page set for the site's tag. If that is the
site's `confirmed_page`, the plugin adds `?joined=newsletter`, `marketing` or `newsletter,marketing`, so
the page can show only what they asked for.

It also adds a signed `key`, valid for two days, that stands in for the person's email address. The page
sends it to `/signup` as `key` instead of `email`, with `extras`: the keys of extra lists they ticked
(`SignupEndpoint::extras()`, filter `rbpr_signup_extras`). A wrong or old key answers `expired_key`.

## Course forms on this site

Someone who already confirmed gets no confirmation email, so a Fluent Form with a double opt-in
FluentCRM feed sends them straight to the page set for its tag in FluentCRM's double opt-in settings.

## Setup on rbcreativesolutions.net

1. Upload and activate this plugin (FluentCRM must be active).
2. In FluentCRM → Settings → Double Opt-in, set the confirmation email's wording and the page
   people land on after confirming.
3. In FluentCRM, set up:
   - Lists `Plugin registered` and `Plugin news`, tags `Plugin registered` and
     `Plugin news requested`.
   - **Plugin registered: welcome** sequence, and an automation *Contact added to list* →
     `Plugin registered` → *Set Sequence Emails*.
   - **Plugin news: support** sequence, and an automation *Contact added to list* →
     `Plugin news` → *Set Sequence Emails*.
   - An automation *Order paid* (FluentCart support products) → *Cancel Sequence Emails* for the
     support sequence, so supporters stop getting asks.
4. In each plugin, point the handler at the endpoint:

   ```php
   new RemoteRegistrationHandler( 'https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register' )
   ```

5. When a plugin is renamed for WordPress.org, add its new slug with the `rbpr_allowed_plugins` filter.

## Hooks

| Hook | Type | Purpose |
| --- | --- | --- |
| `rbpr_allowed_plugins` | filter | Plugin slugs allowed to register. |
| `rbpr_webhook_origins` | filter | Sites whose pages may read a FluentCRM webhook's reply. Default `https://tipworld.org`. |
| `rbpr_signup_extras` | filter | Extra lists the confirmation page offers. |
| `rbpr_registered_tag` | filter | Tag every registrant gets. Default `Plugin registered`. |
| `rbpr_registered_list` | filter | List every confirmed registrant joins. Default `Plugin registered`. |
| `rbpr_news_requested_tag` | filter | Tag for registrants who ticked the box. Default `Plugin news requested`. |
| `rbpr_marketing_list` | filter | List for confirmed registrants who ticked the box. Default `Plugin news`. |
| `rbpr_registered` | action | After a registration is saved. |

## Tests

```bash
composer install && composer test
```

Without `composer install`, the tests run with wp-foundation's PHPUnit next to this folder:
`../wp-foundation/vendor/bin/phpunit`.

The FluentCRM calls are tested against fakes built from FluentCRM's developer docs, not a live
FluentCRM. Try one real registration on the site before relying on it.
