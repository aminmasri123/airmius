function publish(test, type, data = {}) {
  process.stderr.write('AI_OFFICE_PLAYWRIGHT ' + JSON.stringify({
    type, title: test.title, line: test.location.line, viewport: test.parent.project()?.name, ...data
  }) + '\n');
}

export default class AirmiusLiveReporter {
  onTestBegin(test) {
    publish(test, 'browser');
  }

  onStepBegin(test, result, step) {
    if (step.category === 'test.step') publish(test, 'step', { step: step.title });
  }

  onStepEnd(test, result, step) {
    for (const { name, path, contentType } of step.attachments) {
      if (contentType === 'image/png' && path) publish(test, 'frame', { name, path });
    }
  }
}
