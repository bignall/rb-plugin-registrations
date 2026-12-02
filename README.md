# RB Plugin Registrations

A site plugin for rbcreativesolutions.net. It receives the free registrations sent by the plugins'
support box (wp-foundation `Support` with `RemoteRegistrationHandler`) and adds them to FluentCRM.

Endpoint: `POST https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register`

## What happens to a registration

| Who | FluentCRM result |
| --- | --- |
| New, marketing box not ticked | Contact with status **transactional**, tags `Plugin registered` and `Plugin: {slug}`. On no list. |
| New, marketing box ticked | Status **pending**, same tags, list `Plugin news`, double opt-in email sent. Becomes **subscribed** on confirming. |
| Existing **subscribed** contact | Tags added. Status, list and names unchanged. No email. |
| Existing **transactional** or **unsubscribed**, box ticked | Moved to **pending** and sent the double opt-in email. |
| Existing **bounced**, **complained** or **spammed** | Tags added. Status left alone. No email. |

The endpoint is public, so it only accepts plugins on its list (filter `rbpr_allowed_plugins`) and
limits each sending site to 20 requests an hour and each email address to 5 a day. Only a JSON
`true` counts as marketing consent.

## Setup on rbcreativesolutions.net

1. Upload and activate this plugin (FluentCRM must be active).
2. In FluentCRM → Settings → Double Opt-in, set the confirmation email's wording and the page
   people land on after confirming.
3. Create the automations:
   - **Registration welcome**: trigger *Tag applied* → `Plugin registered`. The welcome and the
     perks (setup guide, how to get priority support). Transactional contacts can receive these.
   - **Support sequence**: trigger *List applied* → `Plugin news`, and only for contacts with
     status **subscribed**. This is the marketing sequence. Transactional contacts can receive
     email in FluentCRM, so the support asks must never be triggered by the registration tag.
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
| `rbpr_marketing_list` | filter | List for people who tick the box. Default `Plugin news`. |
| `rbpr_registered` | action | After a registration is saved. |

## Tests

```bash
composer install && composer test
```

Without `composer install`, the tests run with wp-foundation's PHPUnit next to this folder:
`../wp-foundation/vendor/bin/phpunit`.

The FluentCRM calls are tested against fakes built from FluentCRM's developer docs, not a live
FluentCRM. Try one real registration on the site before relying on it.
