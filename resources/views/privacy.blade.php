<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Privacy policy · Nearly Home</title>
<style>
body{margin:0;background:#0c0a21;color:#e9e6ff;font:17px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif}
main{max-width:720px;margin:0 auto;padding:40px 22px 64px}
h1{font-size:2rem;margin:0 0 4px}h2{font-size:1.2rem;margin:32px 0 8px;color:#f2cd7d}
p,li{color:#d6d2f2}a{color:#b8acff}.muted{color:#9c97c4;font-size:.95rem}ul{padding-left:22px}
</style>
</head>
<body><main>
<h1>Nearly Home privacy policy</h1>
<p class="muted">Last updated {{ config('privacy.updated') }}</p>

<p>Nearly Home is a puzzle game made by Double Dog Guy. It has no ads, no advertising SDKs, and no tracking across apps or websites. It uses one Google library for crash reports, described below. We don't sell or share your data. This page explains the little the game does send, and why.</p>

<h2>What stays on your phone</h2>
<p>Your progress, settings and stars are saved on your device. Uninstalling the game deletes them there. If Android backup is on for your phone, Android also keeps a copy in your own Google account, so your progress and leaderboard name come back when you reinstall or change phones. We never see that copy. You can turn backup off in your phone's settings.</p>

<h2>Leaderboards (optional)</h2>
<p>If you open the Leaderboard and choose to join, the game sends our server:</p>
<ul>
<li>the public name you pick (please don't use your real name);</li>
<li>your best score and stars for each room and difficulty, and the game version.</li>
</ul>
<p>The server gives your phone a random access key so later scores count for the same name. It doesn't ask for your email, account, contacts, location or device ID. Your name and scores are shown publicly on the leaderboards. If you never join, nothing is sent.</p>

<h2>Error reports</h2>
<p>To fix crashes, the game sends our server error reports: the error message and where in the code it happened, the game version, platform, OS version, device model, screen size and the room you were in. These reports carry no name, account, ID or address. A few other problem notes the game writes itself include your leaderboard player number if you've joined, so we can see which scores a problem affected. These are on by default; turn them off any time in <strong>Settings → Privacy → Send error reports and play stats</strong>, and nothing more is sent.</p>
<p>The Google Play version also uses Google's <strong>Firebase Crashlytics</strong>, because some crashes close the game before it can report them itself. It uses the same switch. While the switch is on, Crashlytics tells Google when the game starts, so we can see how many sessions end in a crash. After a crash it sends where in the code it happened, the time, the game version, and your device model, Android version and free memory and storage. These carry random IDs made for this copy of the game, which change if you reinstall it. They don't include your name, account, leaderboard name or advertising ID. Google handles this data for us and keeps crash reports for 90 days (<a href="https://firebase.google.com/support/privacy">Firebase privacy information</a>). In versions before 0.273.0, turning the switch off did not stop Crashlytics.</p>

<h2>Play stats</h2>
<p>To find rooms that are too hard, the game also sends a short anonymous note when you clear or leave a room, or switch away from the game during one and come back: the room, difficulty, how many launches and misses it took, whether you used Hint or a kit, how long it took, and your stars and score. It also sends a note the first time you reach a few points in the game, such as finishing a planet, seeing the unlock screen or sharing a picture, with your difficulty and how many rooms and stars you had. These notes carry no name, account, ID or leaderboard number. We keep them for up to a year, without your device model, and then delete them. They use the same setting, now called <strong>Send error reports and play stats</strong>.</p>

<h2>Feedback (optional)</h2>
<p>If you choose <strong>Send feedback</strong> in the game, it sends our server the answer you pick, your comment if you write one, the last room you played, your difficulty, how many rooms you've cleared, and the game and engine version, platform, OS version, device model and screen size. It doesn't include your leaderboard name, an account or an ID, so we can't reply. Please don't write personal details in the comment. Nothing is sent until you tap Send, and this doesn't depend on the error report setting. We keep feedback only as long as we need it to improve the game.</p>

<h2>Purchases</h2>
<p>The full game is a one-time purchase through Google Play. Google handles the payment under its own privacy policy; we never see your payment details. The game only learns whether you own the full game.</p>

<h2>Our server</h2>
<p>Our server sees your phone's IP address when the game connects, as every website does. It's used briefly to stop abuse, such as score flooding, and isn't stored with your name or scores. Our access logs keep only the first part of an address, and never an access key. A log of server faults can hold a full address for a short time. If you sign in on our website, we also keep your address and browser type with that sign-in until it ends. Everything is sent over HTTPS.</p>

<h2>Keeping and deleting your data</h2>
<p>Leaderboard names and scores are kept while the leaderboards run. Error reports are kept only as long as we need them to fix problems. To have your leaderboard name and scores deleted, contact us with the name you used.</p>

<h2>Children</h2>
<p>The game doesn't ask for personal information. The leaderboard name and an optional feedback comment are the only things a player types in. Offensive names are refused, and we hide any name that looks like a real name or contact details.</p>

<h2>Contact</h2>
@if (config('privacy.contact'))
<p>Questions or deletion requests: <a href="mailto:{{ config('privacy.contact') }}">{{ config('privacy.contact') }}</a></p>
@else
<p>Questions or deletion requests: use the contact email on the game's Google Play page.</p>
@endif
<p>If this policy changes, we'll update this page and the date at the top.</p>
</main></body></html>
