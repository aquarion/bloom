<x-mail::message>
# Your account has been archived

Hi {{ $name }},

Because your account was inactive for a while, it has now been archived. We've kept your passkey details and a list of your connected accounts so that you can restore it, but Bloom no longer has access to those accounts. Any subscription has been cancelled.

If you'd like your account back, just try signing in again — we'll walk you through restoring or deleting it. If you restore it, you'll need to reconnect your accounts, and only the passkey you sign in with will be carried over.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
