# Mattermost communication provider (communication_mattermost)

Gives a Moodle course a private Mattermost channel. Enrolled people who have a Mattermost account join it, people who leave the course leave the channel, and the course page links to it.

Moodle 4.3 added communication providers: plugins that connect a course to a chat system. Moodle ships two, Matrix and a plain custom link ([Communication](https://docs.moodle.org/en/Communication)). This is a provider for Mattermost, which many schools already run. Before it, Mattermost users had notification relays only, and Rocket.Chat users had separate activity and local plugins rather than a provider.

Supports Moodle 4.5 LTS to 5.3. Tested with Mattermost 12.1.

## What it does

- **A private channel per course**, in a team you choose, named after the course room name (cut to Mattermost's 64 characters), with an optional channel purpose.
- **Members follow enrolments.** People are matched to Mattermost accounts by email (case does not matter). They are added to the team first, then to the channel. Suspended users are left out.
- **Nobody gets a new Mattermost account.** People without one are left waiting, not failed. An hourly task adds them once they have an account (Moodle's own sync runs only once a week).
- **Leaving works after an email change.** The Mattermost account found for each person is remembered, so they are removed from the channel even if they changed their Moodle email since.
- **Deleting a course archives its channel.** Nothing is deleted for good in Mattermost; the messages stay. A channel archived by hand is restored if the room is made again.
- **A connection check** in the settings tells you the first thing to fix: provider feature off, server not answering, request blocked by Moodle's HTTP security, token refused, token not an admin, team not found.

## What it does not do

- **No roles.** Teachers and students are all plain channel members. Make teachers channel admins in Mattermost if needed.
- **No group channels tested.** Moodle can give each course group a room; that path uses the same code but has no test of its own here.
- **No account creation and no single sign-on.** Sign people in to Mattermost the way you already do, with the same email they have in Moodle.
- **Email is trusted as the match.** Whoever owns a Mattermost account with a person's Moodle email is the one who joins. Keep "Email change confirmation" on in Moodle (Site administration > General > Security > Site security settings) so people cannot switch to someone else's address without access to it.
- Removing someone from the course removes them from the channel, not from the team.

## Requirements

- Moodle 4.5 to 5.3, with "Enable communication providers" turned on (Site administration > Development > Experimental settings). Moodle still marks communication providers as experimental.
- A Mattermost server (tested with 12.1) and an access token of a system admin account (a personal access token or a bot token), so it can add people to the team and make private channels.

## Set up

1. Install the plugin.
2. Turn on communication providers: Site administration > Development > Experimental settings > Enable communication providers.
3. Site administration > Plugins > Communication > Mattermost: the server address (as people open it, such as `https://chat.example.edu`), the team name from its address, and the access token. Then open "Check the connection".
4. If Mattermost runs on your own network or on a port other than 80 and 443, Moodle's HTTP security blocks it by default. Allow the host and port in Site administration > General > Security > HTTP security. The check tells you when this is the problem.
5. In a course: More > Communication, choose Mattermost, set the room name and purpose, save. The channel is made on the next cron run, and the course page then shows that the room is ready.

## Privacy

Emails are sent to the Mattermost server to find accounts. The Mattermost account id found for each person is stored in Moodle and is exported and deleted with privacy requests. Messages live in Mattermost; set retention there.

## Tests

PHPUnit and Behat on Moodle 4.5 and 5.3, against a real Mattermost 12.1 server (the `mattermost-preview` image) in CI, not a mock. The tests make course channels, enrol and unenrol people, wait for an account that does not exist yet, change an email, rename, archive and restore, and run the connection check against a bad token, a missing team and a blocked port. The Behat test turns the channel on from the course's Communication page as a teacher and then checks the channel and its members in Mattermost.

## Licence

GPL v3 or later. Made by [DevLMS](https://devlms.com).
