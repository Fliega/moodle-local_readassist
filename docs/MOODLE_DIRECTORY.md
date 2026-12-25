# Listing for the Moodle plugins directory

## Name

ReadAssist: text to speech, dictionary and reading aids

## Short summary

Read aloud toolbar for Moodle 4.5 to 5.3 with sentence highlighting, dictionary, dyslexia-friendly fonts and colour tints. Works in quizzes, with an exam mode that switches study tools off. Beta release.

## Description

### Read aloud, also in the exam

Students with dyslexia, low vision or a different first language often need a text read to them. Two questions follow for the institution: where is the text sent, and what else can the tool do during an exam?

ReadAssist adds a toolbar to Moodle pages and speaks with the voices installed on the student's device. Administrators and teachers decide in which categories, courses and activities each function is available. A quiz can offer read aloud as an accommodation while the dictionary and study tools are off.

### Listening to a page

- Sentences and words are highlighted while they are spoken, and a spotlight can dim the other lines
- There are five speeds, a choice of voices, and buttons for the previous and next sentence
- Each quiz question has its own Listen button for the question and its answer options
- In a Book, reading continues with the next chapter
- Pronunciation rules for the site or a course correct names and technical terms

### Reading and studying

Students can switch to the fonts Atkinson Hyperlegible or OpenDyslexic, widen the text spacing or tint the background. Bionic reading and a speed reader are included.

After a dictionary pack has been installed, a double click on a word shows its definition, phonetic spelling, syllables and synonyms. A study drawer offers the outline of the page, sentences selected as key points, and flashcards. Cards can be exported for Anki, and the page as Cornell notes. The key points are chosen by word statistics in the browser. The plugin uses no AI.

### Three modes for courses and exams

- Full Study: all functions
- Exam-Safe: read aloud, line spotlight, fonts, spacing and colour tints only
- No-Go: ReadAssist does not load for students

A mode can be set for the site, a category, a course or a single activity. Once a category or course is Exam-Safe or No-Go, the levels inside it can only be stricter. In Safe Exam Browser, Exam-Safe is used by default. The server also refuses dictionary requests on such pages.

### Is the text sent anywhere?

By default, no. Only voices that run on the device are used, and the dictionary is stored on your Moodle server.

Some browsers also offer online voices, such as the Natural voices of Microsoft Edge and the Google voices of Chrome on computers. With these, the browser sends the text being read to its maker. ReadAssist does not use them unless an administrator allows online voices in the site policy. If you allow them, mention it in your privacy notice.

### Personal data

Flashcards and voice settings stay in the student's browser. The usage totals are counted per course and day, without user ids. The only personal data that the plugin keeps on the server is the reading language a user has selected, which is covered by the Moodle Privacy API. Your server contacts kaikki.org, or another source you enter, to build dictionary packs, and GitHub for the list of packs.

### Who sets the rules

Every user, guests included, can use the toolbar where the policy allows it. Editing teachers and managers set the mode of their courses and activities. Managers also have the control centre and the policies of categories.

### Start in five steps

1. Install the plugin. It is switched on for the whole site in Full Study mode at once, so do this on a test site first.
2. Open Site administration > Plugins > Local plugins > ReadAssist control centre.
3. Set the mode and the locks under Site policy.
4. Install a dictionary pack for your languages. This needs cron and the PHP extensions sqlite3 and zlib.
5. Set Exam-Safe or No-Go in the settings of your exams, and check the page with the student preview.

### Known limits

- This is a beta release.
- Voices and their quality depend on the device and browser. A device may have no voice for a language.
- The Android version of the Moodle App cannot speak. It opens the page in the browser of the device.
- Flashcards do not move from one browser to another.
- Listening to a selected passage or defining a word starts with a text selection, so keyboard users need caret browsing for it.
- The control centre contains an accessibility report in the VPAT 2.5 format, which names the criteria that are only partly met.

## Tags

text to speech, read aloud, accessibility, dyslexia, dictionary, screen reading, exam accommodation, reading aids

## Links

- Source code: https://github.com/Fliega/moodle-local_readassist
- Documentation: https://github.com/Fliega/moodle-local_readassist#readme
- Issue tracker: https://github.com/Fliega/moodle-local_readassist/issues
