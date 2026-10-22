import {
    createMemoryHistory,
    createRouter,
    createWebHashHistory,
} from 'vue-router';
import RequirementsEditor from '@/components/workspace/RequirementsEditor.vue';
import SourceReview from '@/components/workspace/SourceReview.vue';
import DocumentsWorkspace from '@/components/workspace/DocumentsWorkspace.vue';
import GenerationWorkspace from '@/components/workspace/GenerationWorkspace.vue';
import ProjectSettings from '@/components/workspace/ProjectSettings.vue';
import ProjectActivity from '@/components/workspace/ProjectActivity.vue';

export function createWorkspaceRouter() {
    return createRouter({
        history: import.meta.env.SSR
            ? createMemoryHistory()
            : createWebHashHistory(),
        routes: [
            { path: '/', redirect: '/source' },
            {
                path: '/source',
                component: SourceReview,
                props: { mode: 'source' },
            },
            {
                path: '/target',
                component: SourceReview,
                props: { mode: 'target' },
            },
            {
                path: '/requirements',
                component: RequirementsEditor,
            },
            {
                path: '/documents',
                component: DocumentsWorkspace,
            },
            {
                path: '/generation',
                component: GenerationWorkspace,
            },
            {
                path: '/activity',
                component: ProjectActivity,
            },
            {
                path: '/settings',
                component: ProjectSettings,
            },
        ],
    });
}
