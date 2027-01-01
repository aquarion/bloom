---
title: Privacy Policy
last_updated: "2027-01-01"
---

Bloom is operated by **[Istic Networks Ltd.](https://istic.co)**, registered in England and Wales. Contact: [hello@istic.net](mailto:hello@istic.net) · [istic.co](https://istic.co).

## 1. Data we collect

When you create an account, we collect:

- **Name and email address** — to identify your account and send emails about it, such as passkey recovery and inactivity warnings.
- **Passkey credentials** — a cryptographic public key, credential ID, and usage counter enabling passwordless sign-in. Your private key never leaves your device.
- **Session data** — IP address, browser user agent, and activity timestamps to maintain your login session.
- **Account activity** — when you last used Bloom, recorded when you sign in or add a passkey and at most once an hour while you use Bloom, and whether we have sent you an inactivity warning, so we can archive accounts that are no longer used.
- **Social account credentials** — your Mastodon handle and instance URL, or your Bluesky handle, permanent account ID (DID) and server address, and the access tokens used to fetch your home feed. If you connect Bluesky with an app password, we send it to your server once and don't keep it. If you connect by approving Bloom on your server, we also store a private key that Bloom uses to sign its requests. The tokens and key are encrypted.
- **Feed preferences** — the choices you make about your feed, in settings or while using it. These include words you mute, how old posts can be, how many posts to fetch from each connected account, how to treat content warnings and sensitive media, whether to reduce motion, and your always-shown authors. Those are the handles of people whose whole account carries a content warning that you have revealed, so that their posts skip it from then on.

We also collect:

- **Analytics data** — page views and in-app events via Matomo (stat.istic.net). IP addresses are anonymised after recording. We do not build advertising profiles.

## 2. Legal basis for processing

| Data | Purpose | Legal basis |
|---|---|---|
| Name, email | Account management, passkey recovery | Contract (UK GDPR Art. 6(1)(b)) |
| Passkey credentials | Authentication | Contract (UK GDPR Art. 6(1)(b)) |
| Session data | Maintaining your login session | Contract (UK GDPR Art. 6(1)(b)) |
| Social credentials and tokens | Fetching your social feed | Contract (UK GDPR Art. 6(1)(b)) |
| Feed preferences | Showing your feed the way you set it up | Contract (UK GDPR Art. 6(1)(b)) |
| Account activity | Warning about and archiving inactive accounts | Legitimate interests (UK GDPR Art. 6(1)(f)) |
| Archived account data (see section 5) | Letting you restore or delete an archived account | Legitimate interests (UK GDPR Art. 6(1)(f)) |
| Analytics | Product improvement | Legitimate interests (UK GDPR Art. 6(1)(f)) |

## 3. How we use your data

We use your data only to operate Bloom. We do not sell your data, share it with advertisers, or use it for any purpose unrelated to the service.

## 4. Third parties

- **Matomo** — analytics hosted on stat.istic.net, configured to anonymise IP addresses. Data does not leave our infrastructure.
- **Mastodon and Bluesky providers** — we communicate with your connected provider's API on your behalf. Credentials are stored only to maintain this connection.
- **Bluesky's account directory** — when you connect a Bluesky account, we look up your handle, then ask [plc.directory](https://plc.directory) which server your account is on. It receives your account ID, but nothing that links it to your Bloom account.
- **Gravatar** — your profile icon in Bloom comes from [Gravatar](https://gravatar.com), run by Automattic. When you are signed in, your browser requests it using a hash of your email address, so Gravatar receives that hash and your IP address. If your address has a Gravatar account, Gravatar can link the request to it. If not, we show your initials.
- **The front page's public feed** — our front page shows recent posts from the public timeline of a Mastodon server, which is named alongside each post. Our server fetches them and keeps a temporary copy for up to seven days. We don't send that server any information about you when we do.
- **Images in posts** — on the front page and in your feed, your browser loads avatars, photos, and link previews directly from wherever they are hosted. That includes Mastodon and Bluesky servers, favicone.com for website icons, and YouTube for video thumbnails. Those services receive your IP address and browser details, as they would if you visited them.

## 5. Data retention

- Account data (name, email, passkeys) is held until you delete your account, or until it is archived for inactivity. See "Inactive accounts" below for what we keep then.
- Feed preferences are held until you change them, delete your account, or your account is archived. Those set for one connected account are also deleted when you disconnect it.
- Session data is cleared on logout or after two weeks of inactivity.
- Access tokens and keys for your social accounts, and Bluesky account IDs, are deleted when you disconnect an account, delete your Bloom account, or your account is archived. When you disconnect a Bluesky account that you connected by approving Bloom, we also ask your server to end the sign-in. Handles and instance URLs are deleted when you disconnect an account or delete your Bloom account, but are kept if your account is archived.
- Analytics data is retained for 13 months, then automatically deleted.

### Inactive accounts

If you don't use Bloom for 90 days, we archive your account. We aim to email you a warning after 83 days, and we email you again once the account is archived. Signing in, or opening any page while signed in, restarts the 90 days. Accounts that haven't been used since we introduced archiving in July 2026 are not archived automatically.

When we archive an account, we delete the account itself, including your email address, your feed preferences, and the access tokens and keys for your social accounts. We keep:

- **Your name**, your old account number, and the date the account was archived.
- **A hash of your email address**, in place of the address itself. The address isn't stored in readable form, but anyone with the hash who already knows or guesses your address could check that it matches. We use it to recognise your address when you ask for your account back.
- **Your passkey credentials** — the public key, credential ID, usage counter, supported connection types, and the name you gave each passkey — so you can still prove the account is yours.
- **Your list of connected accounts** — the provider, type of feed, instance URL, and handle.

We keep this archive until you restore or delete the account. There is currently no automatic expiry date.

To do either, sign in with your old passkey, or ask for a recovery email at the address you used. To restore an account you also need to confirm the email address it used. Restoring creates a new account from the archive, and you will need to reconnect your social accounts. Only the passkey you sign in with is carried over. If you use a recovery email instead, none are, so you will need to add a new one. The rest of the archive is then deleted. Deleting erases the archive permanently. You can also email [hello@istic.net](mailto:hello@istic.net) and ask us to delete it.

If you sign up again with the same email address instead of restoring, the old archive is not removed, and deleting the new account does not delete it. Email us if you want it erased.

## 6. Your rights

Under UK GDPR you have the right to access, rectify, erase, restrict, port, and object to processing of your personal data. To exercise any right, email [hello@istic.net](mailto:hello@istic.net). We will respond within one calendar month.

## 7. Complaints

To complain about how we handle your data, contact the Information Commissioner's Office (ICO): [ico.org.uk](https://ico.org.uk) · 0303 123 1113.
