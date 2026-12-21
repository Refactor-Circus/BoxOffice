import { useTestModule } from '@refactor-circus/atrium/testing'
import BoxOffice from '../src/atrium'

// BoxOffice's registrations, strings and routes, in every test file's app.
useTestModule(BoxOffice)
