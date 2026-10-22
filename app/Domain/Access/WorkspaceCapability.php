<?php

namespace App\Domain\Access;

enum WorkspaceCapability: string
{
    case Read = 'read';
    case Export = 'export';
    case EditDraft = 'edit_draft';
    case UploadSource = 'upload_source';
    case RequestGeneration = 'request_generation';
    case ReviewSpecification = 'review_specification';
    case ApproveSpecification = 'approve_specification';
    case ManageWorkspace = 'manage_workspace';
}
