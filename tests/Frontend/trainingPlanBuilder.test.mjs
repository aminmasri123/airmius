import assert from 'node:assert/strict'
import fs from 'node:fs'
import test from 'node:test'
import { planWizardSteps } from '../../resources/js/support/trainingOptions.js'

const modalSource = fs.readFileSync('resources/js/Components/Training/TrainingPlanCreateModal.vue', 'utf8')
const builderSource = fs.readFileSync('resources/js/Components/Training/PlannedExerciseBuilder.vue', 'utf8')
const itemFormSource = fs.readFileSync('resources/js/Components/Training/TrainingPlanItemForm.vue', 'utf8')
const editPageSource = fs.readFileSync('resources/js/Pages/Auth/Dashboard/Training/PlanItemEdit.vue', 'utf8')

test('web plan creation wizard uses 4 streamlined steps without flat unit todos', () => {
    assert.equal(planWizardSteps.length, 4)
    assert.match(modalSource, /PlannedExerciseBuilder/)
    assert.doesNotMatch(modalSource, /v-model="planForm\.item_todos"/)
    assert.doesNotMatch(modalSource, /v-for="metric in planSport\.metrics"/)
    assert.match(modalSource, /planWizardStep === 3/)
    assert.doesNotMatch(modalSource, /planWizardStep === 4/)
    assert.doesNotMatch(modalSource, /planWizardStep === 5/)
})

test('PlannedExerciseBuilder supports sets, modes, weight, rest quick-chips, and shared item editing', () => {
    for (const token of ['reps', 'time', 'distance', 'rounds', 'weight_kg', 'rest_seconds', 'copyFirstSetToAll', 'setAllRestSeconds', 'expandedKeys', 'toggleAllExpanded', 'exerciseSummary']) {
        assert.match(builderSource, new RegExp(token))
    }
    assert.match(itemFormSource, /PlannedExerciseBuilder/)
    assert.match(itemFormSource, /form\.planned_exercises/)
    assert.match(editPageSource, /planned_exercises:/)
})
