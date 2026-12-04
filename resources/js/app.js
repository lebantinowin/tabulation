import './bootstrap';
import { setupJudgeScoring } from './judge-scoring';
import { Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';

const scoring = document.getElementById('judge-scoring');
if (scoring) setupJudgeScoring(scoring);

Livewire.start();
