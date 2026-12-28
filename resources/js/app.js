import './bootstrap';
import { setupJudgeScoring } from './judge-scoring';
import { setupBulkDelete } from './bulk-delete';
import { Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';

document.querySelectorAll('form.bulk-delete').forEach(setupBulkDelete);

const scoring = document.getElementById('judge-scoring');
if (scoring) setupJudgeScoring(scoring);

Livewire.start();
