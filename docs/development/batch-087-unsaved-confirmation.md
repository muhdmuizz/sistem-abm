# Batch 087 — Unsaved changes confirmation

Baseline `2bfda11889ce7112f78845a43e03899164f2cff7`. Following the owner's request to replace native application confirmation prompts, this bounded change moves the existing warning about unsaved changes in other forms to the shared accessible in-system dialog. When the submitted form also requires confirmation, both messages remain separate and both must be accepted before submission. Cancel preserves unsaved changes and prevents submission. Browser-controlled `beforeunload` warnings and specialised financial-editor confirmations remain unchanged. AD-013 and JDS/JES 1.2.0 apply; no access, financial or data rules change.

Implementation and verification are in progress. UAT remains pinned for active testing; owner acceptance is pending.
