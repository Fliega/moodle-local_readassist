# Feature reference

This page describes the functions of ReadAssist in detail. The [README](../README.md) has the overview.

## Reading toolbar

- The toolbar is available in a corner of every page on which the policy allows it. `Alt+K` opens and closes it, `Alt+R`
  starts and pauses reading. Reading starts with the first sentence on screen.
- Sentences and words are highlighted without changing the page. A ring shows the progress. There are buttons for the
  previous and the next sentence, five speeds from 0.85 to 1.75, and a voice picker.
- The spoken sentence is kept on screen. After scrolling away, the button *Back to the spoken text* appears.
- A line spotlight dims everything except the line that is being read.

## Voices and pronunciation

- Natural and premium voices of the device are listed before older voices. Voices that send the text to the browser
  maker are used only when the site allows them.
- Pronunciation rules of the site and the course apply to whole words or patterns, in any letter case, for one language
  or for all.
- Citation marks such as [12] are skipped, web addresses are read as "web link", and English abbreviations are read in
  full depending on the context ("Dr. Smith" as Doctor, "Oak Dr." as Drive). Quoted speech is read slightly higher.
- Text in another language is read with a voice for that language.

## Selection and dictionary

- Selected text can be read aloud.
- Double-clicking a word, or selecting it and choosing *Define*, opens the dictionary card with syllables, IPA, part of
  speech, definitions, examples, synonyms and a slow pronunciation.

## Study drawer

- **Key points:** the most informative sentences of the page, selected in the browser with the TF-IDF method. Each one
  links to its place in the page.
- **Outline:** the headings of the page.
- **Flashcards:** a card stores the word, its definition and the sentence around it in the browser, per course.
- **Exports:** Anki deck (`.csv`) and Cornell notes (`.md`) with the outline and key points. They are created in the
  browser, and nothing is sent to the server.
- **Reading time:** estimated time for reading and for listening.

## Reading aids

- **Reading display:** Atkinson Hyperlegible or OpenDyslexic, wider text spacing (WCAG 1.4.12) and seven colour tints
  for the content area. It is also available in Exam-Safe mode.
- **Bionic reading:** the first letters of each word are shown stronger, without changing the page.
- **Speed reading (RSVP):** 250 to 750 words per minute with a fixed focus letter.
- **Focus sound:** brown noise generated in the browser.

## Quiz and Book

- On quiz attempt and review pages, every question has a *Listen* button next to its number. It reads the question
  number, the question text and the answer options, and can pause and resume.
- Read aloud stays available in Exam-Safe mode, so that a quiz can allow it as an accommodation while the study tools
  are off.
- On a Book chapter, only the chapter is read, not the navigation. At the end, a countdown of five seconds opens the
  next visible chapter and reading continues. *Stay here* cancels it. Some browsers require one press of the play button
  on the new page.

## Moodle App

- A reading player is shown above the tab bar on course and activity pages. It reads the formatted text of pages, Book
  chapters and quiz questions with the voices of the device and follows the pronunciation rules and the policy of the
  site.
- A study sheet offers key points, the dictionary for a selected word, wider text spacing and colour tints.
- The *ReadAssist* item in the app menu switches the player on or off for the device.
- The Android app has no speech in its web view. There, the play button opens the page in the browser of the device,
  with the user logged in, and the toolbar reads it.

## Policies

- There are four tiers: site, course category (every level), course and activity. The site policy is the starting point.
  Once a category, course or activity is Exam-Safe or No-Go, everything inside it can only be made stricter.
- The dictionary, key points, bionic reading and exports can be locked individually while Full Study stays on. Locks set
  on a higher tier also apply below it.
- Pages opened in Safe Exam Browser use Exam-Safe mode, with keyboard shortcuts and downloads off. A site setting
  controls this.
- Teachers see a shield in the toolbar with the policies of the page. They can change the mode and the locks of the
  activity or course there and check the result in a student preview. On No-Go pages, they still see the toolbar, so
  that they can change the policy. Students see nothing.
- Policies are also part of the course settings form, the activity settings forms and the category settings menu.
- Policy changes are logged. Policies, pronunciation rules and counters are deleted with the category, course or
  activity they belong to.

## Control centre

- Overview with the state of the installation, the next recommended step and all category, course and activity policies
- Site policy, site pronunciation rules and dictionary packs
- Anonymous usage totals: read aloud starts, dictionary lookups and uses of study tools per course and day. Counters are
  deleted after 400 days.
- Compliance: accessibility conformance report in the VPAT 2.5 format (WCAG 2.2 edition) for the ReadAssist interface,
  with remarks for every level A and AA criterion, next to the site settings that affect accessibility and data
  protection. It can be downloaded as an HTML document.

## Languages with right-to-left script

The toolbar, the drawers and the player of the Moodle App are mirrored for Arabic, Hebrew and other right-to-left
languages. Text whose direction differs from the page is shown in its own direction.
