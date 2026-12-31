# Forest Park website

The WordPress theme and pages for Forest Park Church of Christ, Crowley, Louisiana.

- `theme/forest-park`: the theme. Pages are ordinary WordPress blocks, with ready-made sections under **Patterns › Forest Park**.
- `content`: the pages, menus and which photos they use. Photos themselves aren't in here.
- `server/setup.sh`: sets up a new Ubuntu 24.04 server. `fp-deploy` then picks up changes from `main` every two minutes.

A page that has been edited in WordPress is never overwritten by `content`.

Sermons, the live stream, the calendar and sign-ups come from Sunday Bridge. **Sign Up** (`/sign-up`) always lists what's open, and the Events page shows the same list only when there is something. Times, address and email are under **Settings › Church Info**. Form replies are under **Form Replies**.

On the server: `fp-password <name>` sets a password. `/etc/fp-host` holds the real web address once there is one (then run `setup.sh` again).
