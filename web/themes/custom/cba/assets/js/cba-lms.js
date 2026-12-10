(function (Drupal, once) {
  'use strict';

  let vimeoApiPromise;

  const lessonProgress = (lesson) => {
    if (!lesson.__cbaProgress) {
      let requirements = {};
      try {
        requirements = JSON.parse(lesson.dataset.cbaRequirements || '{}');
      }
      catch (error) {
        requirements = {};
      }
      lesson.__cbaProgress = {
        requirements,
        reported: new Set(),
        viewedCards: new Set(),
      };
    }
    return lesson.__cbaProgress;
  };

  const updateLessonControls = (lesson, progress) => {
    const button = lesson.querySelector('[data-cba-lesson-complete]');
    const message = lesson.querySelector('[data-cba-progress-message]');
    const next = lesson.querySelector('[data-cba-next-lesson]');
    if (!button) {
      return;
    }

    const completed = Boolean(progress.completed);
    const disabled = completed
      || !progress.is_authenticated
      || !progress.can_complete;
    button.disabled = disabled;
    button.setAttribute('aria-disabled', disabled ? 'true' : 'false');
    button.classList.toggle('is-complete', completed);
    button.textContent = completed ? 'Completed' : 'Complete Lesson';

    if (message) {
      message.hidden = completed || Boolean(progress.can_complete);
    }
    if (next) {
      next.hidden = !completed;
    }

    const state = lessonProgress(lesson);
    state.requirements = progress.requirements || state.requirements;
  };

  const loadVimeoApi = () => {
    if (window.Vimeo) {
      return Promise.resolve(window.Vimeo);
    }
    if (!vimeoApiPromise) {
      vimeoApiPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://player.vimeo.com/api/player.js';
        script.onload = () => resolve(window.Vimeo);
        script.onerror = reject;
        document.head.appendChild(script);
      });
    }
    return vimeoApiPromise;
  };

  const reportRequirement = (lesson, requirement) => {
    const state = lessonProgress(lesson);
    if (
      state.reported.has(requirement)
      || state.requirements[requirement] === true
      || !lesson.dataset.cbaProgressUrl
    ) {
      return Promise.resolve();
    }

    state.reported.add(requirement);
    return fetch(lesson.dataset.cbaProgressUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': lesson.dataset.cbaCsrfToken || '',
        Accept: 'application/json',
      },
      body: JSON.stringify({ requirement }),
      credentials: 'same-origin',
    })
      .then((response) => {
        if (!response.ok) {
          throw new Error('Unable to save Lesson progress.');
        }
        return response.json();
      })
      .then((payload) => {
        if (payload.progress) {
          updateLessonControls(lesson, payload.progress);
        }
      })
      .catch(() => {
        state.reported.delete(requirement);
      });
  };

  const setupLessonVideo = (lesson) => {
    const state = lessonProgress(lesson);
    if (state.requirements.video_complete === true) {
      return;
    }

    const iframe = lesson.querySelector('.cba-lesson-video iframe');
    const video = lesson.querySelector('.cba-lesson-video video');
    const threshold = Number(lesson.dataset.cbaVideoThreshold || 95) / 100;

    if (video) {
      const checkVideo = () => {
        if (video.duration && video.currentTime / video.duration >= threshold) {
          reportRequirement(lesson, 'video_complete');
        }
      };
      video.addEventListener('timeupdate', checkVideo);
      video.addEventListener('ended', () => reportRequirement(lesson, 'video_complete'));
      return;
    }

    if (!iframe) {
      return;
    }

    const sourceMatch = iframe.src.match(/^https?:\/\/(?:www\.)?vimeo\.com\/(\d+)/i);
    if (sourceMatch) {
      iframe.src = `https://player.vimeo.com/video/${sourceMatch[1]}`;
    }

    loadVimeoApi()
      .then((Vimeo) => {
        if (!Vimeo || !Vimeo.Player) {
          return;
        }
        const player = new Vimeo.Player(iframe);
        player.on('timeupdate', (data) => {
          if (Number(data.percent || 0) >= threshold) {
            reportRequirement(lesson, 'video_complete');
          }
        });
        player.on('ended', () => reportRequirement(lesson, 'video_complete'));
      })
      .catch(() => {});
  };

  const renderQuestionFeedback = (container, feedback) => {
    const entries = Array.isArray(feedback)
      ? feedback
      : Object.entries(feedback || {}).map(([questionId, value]) => ({
        question_id: questionId,
        ...value,
      }));

    entries.forEach((item) => {
      const questionId = String(item.question_id || item.questionId || '');
      const question = Array.from(
        container.querySelectorAll('[data-cba-quiz-question]'),
      ).find((candidate) => candidate.dataset.cbaQuestionId === questionId);
      const feedbackElement = question?.querySelector(
        '[data-cba-quiz-question-feedback]',
      );
      if (!feedbackElement) {
        return;
      }

      const isCorrect = Boolean(item.correct);
      feedbackElement.hidden = false;
      feedbackElement.className = `cba-quiz-question__feedback ${isCorrect ? 'cba-quiz-question__feedback--correct' : 'cba-quiz-question__feedback--incorrect'}`;
      const label = feedbackElement.querySelector(
        '[data-cba-quiz-question-feedback-label]',
      );
      const text = feedbackElement.querySelector(
        '[data-cba-quiz-question-feedback-text]',
      );
      if (label) {
        label.textContent = isCorrect ? 'Correct' : 'Incorrect';
      }
      if (text) {
        text.textContent = item.explanation || '';
      }
    });
  };

  const updateCourseProgress = (course) => {
    const rows = course.querySelectorAll('[data-cba-activity]');
    const done = course.querySelectorAll('[data-cba-activity].is-complete').length;
    const total = rows.length;
    const percent = total ? Math.round((done / total) * 100) : 0;
    const text = course.querySelector('[data-cba-progress-text]');
    const bar = course.querySelector('[data-cba-progress-bar]');
    const completion = course.querySelector('[data-cba-course-complete]');
    if (text) text.textContent = `${done} of ${total} activities completed (${percent}%)`;
    if (bar) bar.style.width = `${percent}%`;
    if (completion) completion.hidden = total === 0 || done !== total;
  };

  const clearQuizHash = (dialog) => {
    if (window.location.hash === `#${dialog.id}`) {
      const url = new URL(window.location.href);
      url.hash = '';
      window.history.replaceState(window.history.state, '', url);
    }
  };

  const syncPassedQuiz = (container, result) => {
    // Only persisted results may change course completion. Preview scoring does
    // not save learner state or issue certificates.
    if (!result.passed || !container.dataset.cbaQuizSubmitUrl) return;
    const dialog = container.closest('dialog');
    const course = container.closest('[data-cba-course]');
    if (!dialog || !course) return;
    course.querySelectorAll('[data-cba-quiz-open]').forEach((row) => {
      if (row.dataset.cbaQuizOpen === `#${dialog.id}` && !row.classList.contains('is-complete')) {
        row.classList.add('is-complete');
        dialog.dataset.cbaProgressChanged = '1';
      }
    });
    updateCourseProgress(course);
  };

  const renderQuizResult = (container, quizResult) => {
    syncPassedQuiz(container, quizResult);
    const result = container.querySelector('[data-cba-quiz-result]');
    const status = container.querySelector('[data-cba-quiz-status]');
    const score = container.querySelector('[data-cba-quiz-score]');
    const detail = container.querySelector('[data-cba-quiz-detail]');
    const submit = container.querySelector('[data-cba-quiz-submit]');
    const reset = container.querySelector('[data-cba-quiz-reset]');
    const passMark = Number(quizResult.pass_mark || container.dataset.cbaQuizPassMark || 80);
    const passed = Boolean(quizResult.passed);
    const pending = Boolean(quizResult.pending_review);
    const correct = Number(quizResult.correct || 0);
    const total = Number(quizResult.total || 0);
    const percentage = Number(quizResult.percentage || 0);
    const storedMinimumCorrect = Number(quizResult.minimum_correct);
    const minimumCorrect = storedMinimumCorrect > 0 || passMark === 0 || total === 0
      ? storedMinimumCorrect
      : Math.ceil((total * passMark) / 100);
    const attempts = Number(quizResult.attempts || 0);

    if (result) {
      result.hidden = false;
      result.className = `cba-quiz__result ${passed ? 'cba-quiz__result--passed' : 'cba-quiz__result--failed'}`;
    }
    if (status) {
      status.textContent = pending ? 'Awaiting CBA review' : (passed ? 'Passed' : 'Not passed yet');
    }
    if (score) {
      score.textContent = pending ? 'Your responses have been saved.' : `${correct} of ${total} correct (${percentage}%).`;
    }
    if (detail) {
      detail.textContent = pending ? `CBA will confirm completion after reviewing your responses. Attempt ${attempts}.` : passed
        ? `Great work. This quiz meets the passing requirement. Attempt ${attempts}.`
        : `You need at least ${minimumCorrect} of ${total} correct (${passMark}%) to pass. Review the questions and retake the quiz.`;
    }
    if (!pending && container.dataset.cbaQuizShowFeedback !== '0') {
      renderQuestionFeedback(container, quizResult.question_feedback || []);
    }
    if (submit) {
      submit.hidden = true;
    }
    if (reset) {
      reset.hidden = container.dataset.cbaQuizAllowRetakes === '0';
    }
  };

  Drupal.behaviors.cbaLmsTheme = {
    attach(context) {
      once('cba-flip-card', '[data-cba-flip-card]', context)
        .forEach((card) => {
          const flipCard = () => {
            const flipped = card.classList.toggle('is-flipped');
            card.setAttribute('aria-pressed', flipped ? 'true' : 'false');
            card.setAttribute(
              'aria-label',
              flipped ? 'Show question' : 'Show answer',
            );

            if (flipped) {
              const lesson = card.closest('[data-cba-lesson]');
              if (lesson) {
                const cards = lesson.querySelectorAll('[data-cba-flip-card]');
                const state = lessonProgress(lesson);
                state.viewedCards.add(card);
                if (cards.length > 0 && Array.from(cards).every((item) => state.viewedCards.has(item))) {
                  reportRequirement(lesson, 'flashcards_complete');
                }
              }
            }
          };

          card.addEventListener('click', flipCard);
          card.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
              event.preventDefault();
              flipCard();
            }
          });
        });

      once('cba-categorization', '[data-cba-categorization]', context)
        .forEach((activity) => {
          const bank = activity.querySelector('[data-cba-categorization-items]');
          const items = Array.from(
            activity.querySelectorAll('[data-cba-categorization-item]'),
          );
          const dropzones = Array.from(
            activity.querySelectorAll('[data-cba-categorization-dropzone]'),
          );
          const checkButton = activity.querySelector(
            '[data-cba-categorization-check]',
          );
          const resetButton = activity.querySelector(
            '[data-cba-categorization-reset]',
          );
          const message = activity.querySelector(
            '[data-cba-categorization-message]',
          );
          let selected = null;

          const clearSelection = () => {
            if (selected) {
              selected.classList.remove('is-selected');
              selected = null;
            }
          };

          const selectItem = (item) => {
            if (selected === item) {
              clearSelection();
              return;
            }

            clearSelection();
            selected = item;
            item.classList.add('is-selected');
          };

          const moveItem = (item, dropzone) => {
            dropzone.append(item);
            item.classList.remove('is-dragging', 'is-selected');
            selected = null;
          };

          items.forEach((item) => {
            item.addEventListener('dragstart', (event) => {
              selected = item;
              item.classList.add('is-dragging');
              event.dataTransfer?.setData('text/plain', item.textContent.trim());
              event.dataTransfer?.setData('application/x-cba-item', 'item');
            });

            item.addEventListener('dragend', () => {
              item.classList.remove('is-dragging');
              selected = null;
            });

            item.addEventListener('click', (event) => {
              event.stopPropagation();
              selectItem(item);
            });
          });

          dropzones.forEach((dropzone) => {
            dropzone.addEventListener('dragover', (event) => {
              event.preventDefault();
              dropzone.classList.add('is-over');
            });

            dropzone.addEventListener('dragleave', () => {
              dropzone.classList.remove('is-over');
            });

            dropzone.addEventListener('drop', (event) => {
              event.preventDefault();
              dropzone.classList.remove('is-over');
              if (selected) {
                moveItem(selected, dropzone);
              }
            });

            dropzone.addEventListener('click', () => {
              if (selected) {
                moveItem(selected, dropzone);
              }
            });
          });

          activity.querySelectorAll('[data-cba-categorization-zone]')
            .forEach((zone) => {
              zone.addEventListener('keydown', (event) => {
                if (
                  selected
                  && (event.key === 'Enter' || event.key === ' ')
                ) {
                  event.preventDefault();
                  const dropzone = zone.querySelector(
                    '[data-cba-categorization-dropzone]',
                  );
                  if (dropzone) {
                    moveItem(selected, dropzone);
                  }
                }
              });
            });

          checkButton?.addEventListener('click', () => {
            let correct = 0;

            items.forEach((item) => {
              const zone = item.parentElement?.closest(
                '[data-cba-categorization-zone]',
              );
              const isCorrect = Boolean(
                zone
                && zone.dataset.cbaCategorizationZone
                  === item.dataset.cbaCorrectCategory,
              );
              item.classList.toggle('is-correct', isCorrect);
              item.classList.toggle('is-incorrect', !isCorrect);
              if (isCorrect) {
                correct++;
              }
            });

            if (message) {
              message.hidden = false;
              message.textContent = correct === items.length
                ? 'Correct! All items are in the right categories.'
                : `${correct} of ${items.length} items are in the right categories. Try again.`;
            }
          });

          resetButton?.addEventListener('click', () => {
            items.forEach((item) => {
              bank?.append(item);
              item.classList.remove('is-correct', 'is-incorrect', 'is-selected');
            });
            selected = null;
            if (message) {
              message.hidden = true;
              message.textContent = '';
            }
          });
        });

      once('cba-quiz-open', '[data-cba-quiz-open]', context)
        .forEach((button) => {
          button.addEventListener('click', (event) => {
            event.preventDefault();

            const selector = button.getAttribute('data-cba-quiz-open');
            const dialog = selector ? document.querySelector(selector) : null;
            if (dialog && typeof dialog.showModal === 'function') {
              dialog.showModal();
            }
          });
        });

      const quizHash = window.location.hash.slice(1);
      if (quizHash.startsWith('cba-quiz-')) {
        const dialog = document.getElementById(quizHash);
        if (dialog && typeof dialog.showModal === 'function') {
          // A lesson link opens an unfinished quiz once. Consume its fragment
          // before a later progress refresh can reopen a passed attempt.
          clearQuizHash(dialog);
          const quiz = dialog.querySelector('.cba-quiz');
          if (quiz?.dataset.cbaQuizLastPassed !== '1' && !dialog.open) {
            dialog.showModal();
          }
        }
      }

      once('cba-quiz-dialog', 'dialog.cba-quiz-modal', context)
        .forEach((dialog) => {
          dialog.addEventListener('close', () => {
            clearQuizHash(dialog);
            // Refresh sequential access after a new pass, including Escape.
            if (dialog.dataset.cbaProgressChanged === '1') window.location.reload();
          });
        });

      once('cba-quiz-close', '[data-cba-quiz-close]', context)
        .forEach((button) => {
          button.addEventListener('click', () => {
            const dialog = button.closest('dialog');
            if (dialog) {
              dialog.close();
            }
          });
        });

      once('cba-quiz-submit', '[data-cba-quiz-submit]', context)
        .forEach((button) => {
          button.addEventListener('click', () => {
            const container = button.closest('.cba-quiz');
            if (!container) {
              return;
            }

            const questions = Array.from(
              container.querySelectorAll('[data-cba-quiz-question]'),
            );
            const result = container.querySelector('[data-cba-quiz-result]');
            const status = container.querySelector('[data-cba-quiz-status]');
            const score = container.querySelector('[data-cba-quiz-score]');
            const detail = container.querySelector('[data-cba-quiz-detail]');
            const reset = container.querySelector('[data-cba-quiz-reset]');
            const passMark = Number(container.dataset.cbaQuizPassMark || 80);
            const passRequired = container.dataset.cbaQuizPassRequired !== '0';
            const showFeedback = container.dataset.cbaQuizShowFeedback !== '0';

            let unanswered = 0;
            let correct = 0;
            const answers = {};

            questions.forEach((question) => {
              const written = question.querySelector('[data-cba-written-answer]');
              if (written) {
                answers[question.dataset.cbaQuestionId] = written.value.trim();
                const empty = !written.value.trim();
                question.classList.toggle('is-unanswered', empty);
                if (empty) unanswered++;
                return;
              }
              const inputs = Array.from(question.querySelectorAll('input'));
              const selected = inputs
                .filter((input) => input.checked)
                .map((input) => input.value)
                .sort();
              const expected = inputs
                .filter((input) => input.dataset.cbaCorrect === '1')
                .map((input) => input.value)
                .sort();
              const isAnswered = selected.length > 0;
              const isCorrect = isAnswered
                && selected.length === expected.length
                && selected.every((value, index) => value === expected[index]);
              answers[question.dataset.cbaQuestionId] = selected;

              question.classList.toggle('is-unanswered', !isAnswered);
              question.classList.toggle('is-correct', isCorrect);
              question.classList.toggle('is-incorrect', isAnswered && !isCorrect);
              if (!isAnswered) {
                unanswered++;
              }
              if (isCorrect) {
                correct++;
              }

              if (showFeedback) {
                inputs.forEach((input) => {
                  const answer = input.closest('.cba-quiz-answer');
                  if (answer) {
                    answer.classList.toggle(
                      'is-correct-answer',
                    isCorrect && input.dataset.cbaCorrect === '1',
                    );
                    answer.classList.toggle(
                      'is-selected-answer',
                      input.checked,
                    );
                  }
                });
              }
            });

            if (unanswered > 0) {
              if (result) {
                result.hidden = false;
                result.className = 'cba-quiz__result cba-quiz__result--incomplete';
              }
              if (status) {
                status.textContent = 'Finish the quiz before submitting';
              }
              if (score) {
                score.textContent = `${unanswered} question${unanswered === 1 ? '' : 's'} still need${unanswered === 1 ? 's' : ''} an answer.`;
              }
              if (detail) {
                detail.textContent = 'Choose an answer for every question, then submit again.';
              }
              return;
            }

            const submitUrl = container.dataset.cbaQuizSubmitUrl;
            if (!submitUrl) {
              const percentage = questions.length
                ? Math.round((correct / questions.length) * 100)
                : 0;
              const minimumCorrect = passRequired
                ? Math.ceil((questions.length * passMark) / 100)
                : 0;
              renderQuizResult(container, {
                attempts: 1,
                correct,
                total: questions.length,
                percentage,
                minimum_correct: minimumCorrect,
                passed: !passRequired || (questions.length > 0 && correct >= minimumCorrect),
                pass_mark: passMark,
                question_feedback: questions.map((question) => ({
                  question_id: question.dataset.cbaQuestionId,
                  correct: question.classList.contains('is-correct'),
                  explanation: question.classList.contains('is-correct')
                    ? 'Correct.'
                    : 'Incorrect. Review the explanation and try again.',
                })),
              });
              return;
            }

            button.disabled = true;
            fetch(submitUrl, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': container.dataset.cbaQuizCsrfToken || '',
                Accept: 'application/json',
              },
              body: JSON.stringify({ answers }),
              credentials: 'same-origin',
            })
              .then((response) => response.json().then((payload) => ({
                ok: response.ok,
                payload,
              })))
              .then(({ ok, payload }) => {
                if (!ok || !payload.result) {
                  throw new Error(payload.message || 'Unable to submit the Quiz.');
                }
                renderQuizResult(container, payload.result);
              })
              .catch((error) => {
                button.disabled = false;
                if (result) {
                  result.hidden = false;
                  result.className = 'cba-quiz__result cba-quiz__result--incomplete';
                }
                if (status) {
                  status.textContent = 'Quiz not submitted';
                }
                if (score) {
                  score.textContent = error.message;
                }
                if (detail) {
                  detail.textContent = 'Please try again.';
                }
              });
          });
        });

          once('cba-quiz-init', '.cba-quiz', context)
        .forEach((container) => {
          const attempts = Number(container.dataset.cbaQuizLastAttempts || 0);
          if (attempts > 0) {
            let questionFeedback = [];
            try {
              questionFeedback = JSON.parse(
                container.dataset.cbaQuizLastFeedback || '[]',
              );
            }
            catch (error) {
              questionFeedback = [];
            }
            let savedAnswers = {};
            try {
              savedAnswers = JSON.parse(container.dataset.cbaQuizLastAnswers || '{}');
            } catch (error) {
              savedAnswers = {};
            }
            container.querySelectorAll('[data-cba-quiz-question]').forEach((question) => {
              const input = question.querySelector('[data-cba-written-answer]');
              const saved = savedAnswers[question.dataset.cbaQuestionId];
              if (input && saved) input.value = saved.response || '';
            });
            renderQuizResult(container, {
              attempts,
              correct: Number(container.dataset.cbaQuizLastCorrect || 0),
              total: Number(container.dataset.cbaQuizLastTotal || 0),
              percentage: Number(container.dataset.cbaQuizLastPercentage || 0),
              minimum_correct: Number(container.dataset.cbaQuizLastMinimumCorrect || 0),
              passed: container.dataset.cbaQuizLastPassed === '1',
              pending_review: container.dataset.cbaQuizLastPending === '1',
              pass_mark: Number(container.dataset.cbaQuizPassMark || 80),
              question_feedback: questionFeedback,
            });
          }
        });

      once('cba-quiz-reset', '[data-cba-quiz-reset]', context)
        .forEach((button) => {
          button.addEventListener('click', () => {
            const container = button.closest('.cba-quiz');
            if (!container) {
              return;
            }
            container.querySelectorAll('input').forEach((input) => {
              input.checked = false;
            });
            container.querySelectorAll('[data-cba-written-answer]').forEach((input) => {
              input.value = '';
            });
            container.querySelectorAll('[data-cba-quiz-question]').forEach((question) => {
              question.classList.remove('is-unanswered', 'is-correct', 'is-incorrect');
              question.querySelectorAll('.cba-quiz-answer').forEach((answer) => {
                answer.classList.remove('is-correct-answer', 'is-selected-answer');
              });
              const feedback = question.querySelector(
                '[data-cba-quiz-question-feedback]',
              );
              if (feedback) {
                feedback.hidden = true;
                feedback.className = 'cba-quiz-question__feedback';
                feedback.querySelector('[data-cba-quiz-question-feedback-label]').textContent = '';
                feedback.querySelector('[data-cba-quiz-question-feedback-text]').textContent = '';
              }
            });
            const result = container.querySelector('[data-cba-quiz-result]');
            const submit = container.querySelector('[data-cba-quiz-submit]');
            if (result) {
              result.hidden = true;
            }
            if (submit) {
              submit.hidden = false;
              submit.disabled = false;
            }
            button.hidden = true;
          });
        });

      once('cba-course-enroll', '[data-cba-course-enroll]', context)
        .forEach((button) => {
          button.addEventListener('click', () => {
            if (button.disabled || !button.dataset.cbaCourseEnrollUrl) {
              return;
            }

            const message = button.parentElement?.querySelector(
              '[data-cba-course-enroll-message]',
            );
            button.disabled = true;
            fetch(button.dataset.cbaCourseEnrollUrl, {
              method: 'POST',
              headers: {
                'X-CSRF-Token': button.dataset.cbaCourseCsrfToken || '',
                Accept: 'application/json',
              },
              credentials: 'same-origin',
            })
              .then((response) => response.json().then((payload) => ({
                ok: response.ok,
                payload,
              })))
              .then(({ ok, payload }) => {
                if (!ok || !payload.enrolled) {
                  throw new Error(payload.message || 'Unable to enroll in this Course.');
                }
                button.textContent = 'Enrolled';
                button.classList.add('is-enrolled');
                if (message) {
                  message.textContent = payload.message || 'You are now enrolled in this Course.';
                }
                // Activity access and quiz forms are rendered by the server.
                // Refresh them after enrollment instead of leaving locked rows.
                window.location.reload();
              })
              .catch((error) => {
                button.disabled = false;
                if (message) {
                  message.textContent = error.message;
                }
              });
          });
        });

      once('cba-progress-init', '[data-cba-course]', context)
        .forEach((course) => {
          updateCourseProgress(course);
        });

      once('cba-lesson-progress', '[data-cba-lesson]', context)
        .forEach((lesson) => {
          const state = lessonProgress(lesson);
          const button = lesson.querySelector('[data-cba-lesson-complete]');
          if (!button) {
            return;
          }

          if (state.requirements.content_viewed === false) {
            window.setTimeout(() => reportRequirement(lesson, 'content_viewed'), 300);
          }
          if (state.requirements.video_complete === false) {
            setupLessonVideo(lesson);
          }

          button.addEventListener('click', () => {
            if (button.disabled || !lesson.dataset.cbaCompleteUrl) {
              return;
            }

            button.disabled = true;
            fetch(lesson.dataset.cbaCompleteUrl, {
              method: 'POST',
              headers: {
                'X-CSRF-Token': lesson.dataset.cbaCsrfToken || '',
                Accept: 'application/json',
              },
              credentials: 'same-origin',
            })
              .then((response) => response.json().then((payload) => ({
                ok: response.ok,
                payload,
              })))
              .then(({ ok, payload }) => {
                if (!ok) {
                  throw new Error(payload.message || 'The Lesson is not ready to complete.');
                }
                updateLessonControls(lesson, payload.progress);
              })
              .catch((error) => {
                button.disabled = false;
                const message = lesson.querySelector('[data-cba-progress-message]');
                if (message) {
                  message.hidden = false;
                  message.textContent = error.message;
                }
              });
          });
        });
    }
  };
})(Drupal, once);
