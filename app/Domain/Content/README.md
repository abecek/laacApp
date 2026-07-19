# Content Domain

The Content domain defines neutral `ContentEntry` types (`news`, `changelog`, and future CMS `page`), editorial
statuses, body formats, and publication rules. `ContentPublicationPolicy` validates workflow state and treats due
scheduled entries as effectively published without requiring a scheduler mutation. Admin write actions use these rules
instead of duplicating publication decisions in Filament resources. Effectively published localized slugs remain
immutable until redirect history is implemented.
