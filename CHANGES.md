# Changes

## v0.1.5

- The title and abstract character limit now counts full-width (Zenkaku) characters only: kanji,
  kana and full-width punctuation, letters, digits and spaces. Half-width English text no longer
  counts towards it, so an English submission is no longer held to a limit meant for Japanese.
- The word limit now counts words of half-width text (English, romaji) only; Japanese characters
  are not counted as words. With both limits set, an English submission is held to the word limit,
  a Japanese one to the character limit, and a bilingual one to both.
- The live counter under each field counts the same way, and the settings are now labelled
  "full-width character limit", with help text saying what each limit counts.

See `changelog.md` for the full development history.
