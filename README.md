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
