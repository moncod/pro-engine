# Builder web application

The Vue 3/TypeScript builder currently lives in `resources/js` and is compiled by the
root Vite configuration. Auth/settings retain Inertia routing while each project
workspace uses Vue Router. The Vite development proxy mirrors production `/api`,
`/sanctum`, `/login`, and `/logout` paths.
