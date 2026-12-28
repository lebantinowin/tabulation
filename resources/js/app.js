import './bootstrap';
import './icons';
import { setupContestantPhoto } from './contestant-photo';
import { setupCriterionScore, setupJudgeScoring } from './judge-scoring';
import { setupBulkDelete } from './bulk-delete';
import { Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';

document.querySelectorAll('form.bulk-delete').forEach(setupBulkDelete);

const scoring = document.getElementById('judge-scoring');
if (scoring) setupJudgeScoring(scoring);
document.querySelectorAll('[data-criterion-score]').forEach(setupCriterionScore);

document.querySelectorAll('[data-contestant-photo]').forEach(setupContestantPhoto);

Livewire.start();
