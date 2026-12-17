import assert from 'node:assert/strict'
import fs from 'node:fs'
import test from 'node:test'
import { planWizardSteps } from '../../resources/js/support/trainingOptions.js'

const modalSource = fs.readFileSync('resources/js/Components/Training/TrainingPlanCreateModal.vue', 'utf8')
const editFormSource = fs.readFileSync('resources/js/Components/Training/TrainingPlanEditForm.vue', 'utf8')
const modalStackSource = fs.readFileSync('resources/js/Components/Training/TrainingModalStack.vue', 'utf8')
const builderSource = fs.readFileSync('resources/js/Components/Training/PlannedExerciseBuilder.vue', 'utf8')
const itemFormSource = fs.readFileSync('resources/js/Components/Training/TrainingPlanItemForm.vue', 'utf8')
const editPageSource = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Training/PlanItemEdit.vue', 'utf8')

test('web plan creation wizard uses 4 streamlined steps without redundant fields', () => {
    assert.equal(planWizardSteps.length, 4)
    assert.match(modalSource, /PlannedExerciseBuilder/)
    assert.doesNotMatch(modalSource, /v-model="planForm\.item_todos"/)
    assert.doesNotMatch(modalSource, /v-for="metric in planSport\.metrics"/)
    assert.doesNotMatch(modalSource, /planForm\.cadence/)
    assert.doesNotMatch(modalSource, /planForm\.weeks/)
    assert.doesNotMatch(modalSource, /planForm\.macrocycle/)
    assert.doesNotMatch(modalSource, /planForm\.mesocycle/)
    assert.doesNotMatch(modalSource, /planForm\.deload_week/)
    assert.doesNotMatch(modalSource, /planForm\.item_session_block/)
    assert.doesNotMatch(modalSource, /planForm\.item_goal/)
    assert.doesNotMatch(modalSource, /planForm\.item_level/)
    assert.match(modalSource, /visibleSteps/)
    assert.match(modalSource, /planWizardStep === 1 && !personalPlanOnly/)
    assert.match(modalSource, /planWizardStep === 3/)
    assert.doesNotMatch(modalSource, /planWizardStep === 4/)
    assert.doesNotMatch(modalSource, /planWizardStep === 5/)
})

test('web plan edit form enforces personalPlanOnly, shows errors, and omits removed fields', () => {
    assert.match(modalStackSource, /:personal-plan-only="personalPlanOnly"/)
    assert.match(editFormSource, /personalPlanOnly/)
    assert.match(editFormSource, /role="alert"/)
    assert.match(editFormSource, /form\.errors/)
    assert.doesNotMatch(editFormSource, /form\.cadence/)
    assert.doesNotMatch(editFormSource, /form\.weeks/)
    assert.doesNotMatch(editFormSource, /form\.macrocycle/)
    assert.doesNotMatch(editFormSource, /form\.mesocycle/)
    assert.doesNotMatch(editFormSource, /form\.deload_week/)
})

test('PlannedExerciseBuilder supports sets, modes, weight, rest quick-chips, and shared item editing', () => {
    for (const token of ['reps', 'time', 'distance', 'rounds', 'weight_kg', 'rest_seconds', 'copyFirstSetToAll', 'setAllRestSeconds', 'expandedKeys', 'toggleAllExpanded', 'exerciseSummary']) {
        assert.match(builderSource, new RegExp(token))
    }
    assert.match(itemFormSource, /PlannedExerciseBuilder/)
    assert.match(itemFormSource, /form\.planned_exercises/)
    assert.doesNotMatch(itemFormSource, /form\.calories/)
    assert.doesNotMatch(itemFormSource, /form\.session_block/)
    assert.doesNotMatch(itemFormSource, /form\.goal/)
    assert.doesNotMatch(itemFormSource, /form\.level/)
    assert.match(editPageSource, /planned_exercises:/)
    assert.match(editPageSource, /<details/)
})

test('web exercise library and editor expose permission-gated delete confirmation', () => {
    const librarySource = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Training/ExerciseLibrary.vue', 'utf8')
    const exerciseEditSource = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Training/ExerciseEdit.vue', 'utf8')
    const exerciseCopySource = fs.readFileSync('resources/js/support/exerciseContent.js', 'utf8')

    for (const source of [librarySource, exerciseEditSource]) {
        assert.match(source, /ConfirmationModal/)
        assert.match(source, /can_delete/)
        assert.match(source, /auth\.training\.exercises\.destroy/)
        assert.match(source, /router\.delete/)
    }

    assert.equal((exerciseCopySource.match(/deleteTitle:/g) || []).length, 4)
    assert.equal((exerciseCopySource.match(/deleteBody:/g) || []).length, 4)
    assert.equal((exerciseCopySource.match(/globalBadge:/g) || []).length, 4)
    assert.match(librarySource, /globalBadge/)
    assert.match(exerciseEditSource, /can_create_global/)
    assert.match(exerciseEditSource, /value="global"/)

    for (const file of [
        'public/img/exercises/global-gym-squat.jpg',
        'public/img/exercises/global-gym-squat-muscles.jpg',
        'public/img/exercises/global-gym-squat-form.jpg',
        'public/img/exercises/global-gym-plank.jpg',
        'public/img/exercises/global-gym-plank-muscles.jpg',
        'public/img/exercises/global-gym-plank-form.jpg',
        'public/img/exercises/global-running-skippings.jpg',
        'public/img/exercises/global-running-skippings-muscles.jpg',
        'public/img/exercises/global-running-skippings-form.jpg',
        'public/img/exercises/global-running-intervals.jpg',
        'public/img/exercises/global-running-intervals-muscles.jpg',
        'public/img/exercises/global-football-dribbling.jpg',
        'public/img/exercises/global-football-dribbling-muscles.jpg',
        'public/img/exercises/global-football-passing.jpg',
    ]) {
        assert.equal(fs.existsSync(file), true, `Missing global exercise image: ${file}`)
    }
})

test('plan creation and item editing wire database libraryExercises into the builder', () => {
    const planCreateSource = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Training/PlanCreate.vue', 'utf8')
    const indexSource = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Training/Index.vue', 'utf8')
    const workspaceSource = fs.readFileSync('resources/js/composables/useTrainingWorkspace.js', 'utf8')

    assert.match(planCreateSource, /libraryExercises/)
    assert.match(indexSource, /libraryExercises/)
    assert.match(editPageSource, /libraryExercises/)
    assert.match(editPageSource, /combinedExerciseLibrary/)
    assert.match(workspaceSource, /mergedExerciseLibrary/)
})
