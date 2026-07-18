# Content Domain

The Content domain defines neutral `ContentEntry` types (`news`, `changelog`, and future CMS `page`), editorial
statuses, body formats, and publication rules. `ContentPublicationPolicy` validates workflow state and treats due
scheduled entries as effectively published without requiring a scheduler mutation. Future admin write actions must use
these rules instead of duplicating publication decisions in Filament resources.
